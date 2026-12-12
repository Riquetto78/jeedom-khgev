#!/usr/bin/env python3
"""KHG EV Jeedom Python daemon powered by hyundai-kia-connect-api."""

from __future__ import annotations

import argparse
import asyncio
import datetime as dt
import json
import logging
import os
import signal
import sys
import time
from pathlib import Path
from typing import Any

from aiohttp import web
from hyundai_kia_connect_api import (
    ClimateRequestOptions,
    ScheduleChargingClimateRequestOptions,
    Token,
    VehicleManager,
    WindowRequestOptions,
)
from hyundai_kia_connect_api.exceptions import RateLimitingError

from cci_auth import DEFAULT_BUNDLE_PATH, login_cci, refresh_or_login_cci
from serializer import serialize_vehicle_state, serialize_vehicle_summary

REGION_MAP = {"EU": 1, "CA": 2, "US": 3}
BRAND_MAP = {"kia": 1, "hyundai": 2, "genesis": 3}

logging.basicConfig(
    level=logging.INFO,
    format="[%(asctime)s][%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
)
LOG = logging.getLogger("khgev_daemon")


def _ensure_bearer(token_str: str) -> str:
    val = str(token_str or "").strip()
    if not val:
        return ""
    if val.lower().startswith("bearer "):
        return val
    return f"Bearer {val}"


def _parse_time_hhmm(val: str | None) -> dt.time | None:
    if not val:
        return None
    parts = str(val).strip().split(":")
    if len(parts) < 2:
        return None
    return dt.time(int(parts[0]), int(parts[1]))


class DaemonService:
    """Thread-safe VehicleManager wrapper with OneApp/CCI auth & quota guard."""

    def __init__(self, cfg: dict[str, Any]) -> None:
        self.region_code = str(cfg.get("region", "EU")).upper()
        self.brand_code = str(cfg.get("brand", "kia")).lower()
        self.username = str(cfg.get("username", ""))
        self.password = str(cfg.get("password", ""))
        self.pin = str(cfg.get("pin", ""))
        self.language = str(cfg.get("language", "fr"))
        self.apikey = str(cfg.get("apikey", ""))
        self.port = int(cfg.get("port", 8095))
        self.force_daily_limit = max(1, int(cfg.get("force_daily_limit", 10)))

        self.lock = asyncio.Lock()
        self.vm: VehicleManager | None = None
        self.last_refresh_at: str | None = None
        self.last_error: str = ""
        self.backoff_until: float = 0.0
        self.force_count_date: str = dt.date.today().isoformat()
        self.force_count_today: int = 0
        self._device_id_cache: str | None = None

    def _build_vm(
        self,
        region_code: str | None = None,
        brand_code: str | None = None,
        username: str | None = None,
        password: str | None = None,
        pin: str | None = None,
        language: str | None = None,
    ) -> VehicleManager:
        reg = REGION_MAP.get((region_code or self.region_code).upper(), 1)
        brd = BRAND_MAP.get((brand_code or self.brand_code).lower(), 1)
        return VehicleManager(
            region=reg,
            brand=brd,
            username=username if username is not None else self.username,
            password=password if password is not None else self.password,
            pin=pin if pin is not None else self.pin,
            language=language or self.language,
        )

    def _uses_cci(self, region_code: str, brand_code: str) -> bool:
        return region_code.upper() == "EU" and brand_code.lower() in ("kia", "hyundai")

    def _ensure_authenticated_sync(self, force_login: bool = False) -> VehicleManager:
        if self.vm is None:
            self.vm = self._build_vm()

        if self._uses_cci(self.region_code, self.brand_code):
            now = int(time.time())
            need_refresh = (
                force_login
                or self.vm.token is None
                or (
                    self.vm.token.valid_until is not None
                    and self.vm.token.valid_until.timestamp() <= now + 120
                )
            )
            if need_refresh:
                bundle = refresh_or_login_cci(
                    self.brand_code,
                    self.username,
                    self.password,
                    self.language,
                    DEFAULT_BUNDLE_PATH,
                )
                if not self._device_id_cache:
                    stamp = self.vm.api._get_stamp()
                    self._device_id_cache = self.vm.api._get_device_id(stamp)
                self.vm.token = Token(
                    username=self.username,
                    password=self.password,
                    access_token=_ensure_bearer(bundle["accessToken"]),
                    refresh_token=bundle.get("refreshToken", ""),
                    device_id=self._device_id_cache,
                    valid_until=dt.datetime.fromtimestamp(
                        int(bundle.get("expiresAt", now + 3600)), tz=dt.timezone.utc
                    ),
                    pin=self.pin,
                )
                if not self.vm.vehicles:
                    self.vm.initialize_vehicles()
            elif not self.vm.vehicles:
                self.vm.initialize_vehicles()
        else:
            self.vm.check_and_refresh_token()
            if not self.vm.vehicles:
                self.vm.initialize_vehicles()

        return self.vm

    def _find_vehicle(self, vm: VehicleManager, vin: str) -> Any:
        target = vin.strip().upper()
        for v in vm.vehicles.values():
            if str(getattr(v, "VIN", "")).upper() == target or str(getattr(v, "id", "")).upper() == target:
                return v
        return None

    def _check_backoff(self) -> None:
        now = time.time()
        if now < self.backoff_until:
            wait_s = int(self.backoff_until - now)
            raise RuntimeError(f"API quota backoff active ({wait_s}s remaining)")

    def _handle_api_error(self, exc: Exception) -> None:
        msg = str(exc)
        self.last_error = msg
        if isinstance(exc, RateLimitingError) or "509" in msg or "429" in msg or "Exceeds" in msg:
            self.backoff_until = time.time() + 1800  # 30 minutes
            LOG.warning("Rate limit detected; activating 30-minute backoff.")

    def _run_with_auth_retry_sync(self, fn: Any) -> Any:
        self._check_backoff()
        vm = self._ensure_authenticated_sync(force_login=False)
        try:
            return fn(vm)
        except Exception as exc:
            msg = str(exc).lower()
            if "401" in msg or "unauthorized" in msg or "expired" in msg or "token" in msg:
                LOG.info("Token rejected; refreshing OneApp/CCI session and retrying once.")
                vm = self._ensure_authenticated_sync(force_login=True)
                return fn(vm)
            raise

    async def test_login(self, payload: dict[str, Any]) -> dict[str, Any]:
        reg = str(payload.get("region", self.region_code)).upper()
        brd = str(payload.get("brand", self.brand_code)).lower()
        user = str(payload.get("username", self.username))
        pwd = str(payload.get("password", self.password))
        pin = str(payload.get("pin", self.pin))
        lang = str(payload.get("language", self.language))

        def _do() -> dict[str, Any]:
            vm = self._build_vm(reg, brd, user, pwd, pin, lang)
            if self._uses_cci(reg, brd):
                bundle = login_cci(brd, user, pwd, lang, DEFAULT_BUNDLE_PATH)
                stamp = vm.api._get_stamp()
                dev_id = vm.api._get_device_id(stamp)
                vm.token = Token(
                    username=user,
                    password=pwd,
                    access_token=_ensure_bearer(bundle["accessToken"]),
                    refresh_token=bundle.get("refreshToken", ""),
                    device_id=dev_id,
                    valid_until=dt.datetime.fromtimestamp(
                        int(bundle.get("expiresAt", int(time.time()) + 3600)),
                        tz=dt.timezone.utc,
                    ),
                    pin=pin,
                )
                vm.initialize_vehicles()
            else:
                vm.login()
                vm.initialize_vehicles()
            return {
                "ok": True,
                "vehicles_count": len(vm.vehicles),
                "vehicles": [serialize_vehicle_summary(v) for v in vm.vehicles.values()],
            }

        async with self.lock:
            return await asyncio.to_thread(_do)

    async def get_vehicles(self) -> list[dict[str, Any]]:
        def _do(vm: VehicleManager) -> list[dict[str, Any]]:
            if not vm.vehicles:
                vm.initialize_vehicles()
            return [serialize_vehicle_summary(v) for v in vm.vehicles.values()]

        async with self.lock:
            try:
                return await asyncio.to_thread(self._run_with_auth_retry_sync, _do)
            except Exception as exc:
                self._handle_api_error(exc)
                raise

    async def get_status(self, vin: str, force: bool = False) -> dict[str, Any]:
        def _do(vm: VehicleManager) -> dict[str, Any]:
            v = self._find_vehicle(vm, vin)
            if v is None:
                raise KeyError(f"Vehicle not found: {vin}")
            if force:
                today = dt.date.today().isoformat()
                if self.force_count_date != today:
                    self.force_count_date = today
                    self.force_count_today = 0
                if self.force_count_today >= self.force_daily_limit:
                    raise RuntimeError(
                        f"Daily vehicle wake-up limit reached ({self.force_daily_limit}/day)"
                    )
                self.force_count_today += 1
                vm.force_refresh_vehicle_state(v.id)
            else:
                vm.update_vehicle_with_cached_state(v.id)
            self.last_refresh_at = dt.datetime.now(dt.timezone.utc).isoformat()
            self.last_error = ""
            return serialize_vehicle_state(v)

        async with self.lock:
            try:
                return await asyncio.to_thread(self._run_with_auth_retry_sync, _do)
            except Exception as exc:
                self._handle_api_error(exc)
                raise

    async def execute_action(self, vin: str, fn: Any) -> dict[str, Any]:
        def _do(vm: VehicleManager) -> dict[str, Any]:
            v = self._find_vehicle(vm, vin)
            if v is None:
                raise KeyError(f"Vehicle not found: {vin}")
            action_id = fn(vm, v)
            return {"ok": True, "action_id": action_id}

        async with self.lock:
            try:
                return await asyncio.to_thread(self._run_with_auth_retry_sync, _do)
            except Exception as exc:
                self._handle_api_error(exc)
                raise


def create_app(service: DaemonService) -> web.Application:
    @web.middleware
    async def auth_middleware(request: web.Request, handler: Any) -> web.StreamResponse:
        key = request.headers.get("X-API-Key") or request.query.get("apikey", "")
        if not service.apikey or key != service.apikey:
            return web.json_response({"ok": False, "error": "Unauthorized"}, status=401)
        return await handler(request)

    app = web.Application(middlewares=[auth_middleware])

    async def handle_health(_request: web.Request) -> web.Response:
        return web.json_response(
            {
                "ok": True,
                "region": service.region_code,
                "brand": service.brand_code,
                "authenticated": service.vm is not None and service.vm.token is not None,
                "vehicles_count": len(service.vm.vehicles) if service.vm else 0,
                "last_refresh_at": service.last_refresh_at,
                "last_error": service.last_error,
                "backoff_remaining_s": max(0, int(service.backoff_until - time.time())),
                "force_count_today": service.force_count_today,
                "force_daily_limit": service.force_daily_limit,
            }
        )

    async def handle_test_login(request: web.Request) -> web.Response:
        try:
            payload = await request.json()
            res = await service.test_login(payload if isinstance(payload, dict) else {})
            return web.json_response(res)
        except Exception as exc:
            LOG.warning("Test login failed: %s", exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=400)

    async def handle_vehicles(_request: web.Request) -> web.Response:
        try:
            cars = await service.get_vehicles()
            return web.json_response({"ok": True, "vehicles": cars})
        except Exception as exc:
            return web.json_response({"ok": False, "error": str(exc)}, status=502)

    async def handle_status(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        force = request.query.get("force", "0") in ("1", "true", "True")
        try:
            data = await service.get_status(vin, force=force)
            return web.json_response({"ok": True, "data": data})
        except KeyError as exc:
            return web.json_response({"ok": False, "error": str(exc)}, status=404)
        except Exception as exc:
            status = 429 if "backoff" in str(exc).lower() or "limit" in str(exc).lower() else 502
            return web.json_response({"ok": False, "error": str(exc)}, status=status)

    async def _action(request: web.Request, fn: Any) -> web.Response:
        vin = request.match_info["vin"]
        try:
            res = await service.execute_action(vin, fn)
            return web.json_response(res)
        except KeyError as exc:
            return web.json_response({"ok": False, "error": str(exc)}, status=404)
        except NotImplementedError as exc:
            return web.json_response({"ok": False, "error": str(exc)}, status=501)
        except Exception as exc:
            return web.json_response({"ok": False, "error": str(exc)}, status=502)

    async def handle_climate_start(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        opts = ClimateRequestOptions(
            set_temp=float(body.get("temperature", 21.0)),
            duration=int(body.get("duration", 10)),
            defrost=bool(body.get("defrost", False)),
            climate=bool(body.get("climate", True)),
            heating=int(body.get("heating", 0)),
            steering_wheel=int(body.get("steering_wheel", 0)),
            front_left_seat=int(body.get("front_left_seat", 0)),
            front_right_seat=int(body.get("front_right_seat", 0)),
            rear_left_seat=int(body.get("rear_left_seat", 0)),
            rear_right_seat=int(body.get("rear_right_seat", 0)),
        )
        return await _action(request, lambda vm, v: vm.start_climate(v.id, opts))

    async def handle_climate_stop(request: web.Request) -> web.Response:
        return await _action(request, lambda vm, v: vm.stop_climate(v.id))

    async def handle_lock(request: web.Request) -> web.Response:
        return await _action(request, lambda vm, v: vm.lock(v.id))

    async def handle_unlock(request: web.Request) -> web.Response:
        return await _action(request, lambda vm, v: vm.unlock(v.id))

    async def handle_charge_start(request: web.Request) -> web.Response:
        return await _action(request, lambda vm, v: vm.start_charge(v.id))

    async def handle_charge_stop(request: web.Request) -> web.Response:
        return await _action(request, lambda vm, v: vm.stop_charge(v.id))

    async def handle_charge_limits(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        ac = int(body.get("ac", 80))
        dc = int(body.get("dc", 80))
        return await _action(request, lambda vm, v: vm.set_charge_limits(v.id, ac, dc))

    async def handle_charge_current(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        level = int(body.get("level", 1))
        return await _action(request, lambda vm, v: vm.set_charging_current(v.id, level))

    async def handle_charge_port(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        action = str(body.get("action", "open")).lower()
        if action == "close":
            return await _action(request, lambda vm, v: vm.close_charge_port(v.id))
        return await _action(request, lambda vm, v: vm.open_charge_port(v.id))

    async def handle_charge_schedule(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        d1 = body.get("first_departure") or {}
        d2 = body.get("second_departure") or {}
        opts = ScheduleChargingClimateRequestOptions(
            first_departure=ScheduleChargingClimateRequestOptions.DepartureOptions(
                enabled=bool(d1.get("enabled", False)),
                days=[int(x) for x in (d1.get("days") or [1, 2, 3, 4, 5])],
                time=_parse_time_hhmm(d1.get("time")) or dt.time(7, 30),
            ),
            second_departure=ScheduleChargingClimateRequestOptions.DepartureOptions(
                enabled=bool(d2.get("enabled", False)),
                days=[int(x) for x in (d2.get("days") or [0])],
                time=_parse_time_hhmm(d2.get("time")) or dt.time(18, 0),
            ),
            charging_enabled=bool(body.get("charging_enabled", False)),
            off_peak_start_time=_parse_time_hhmm(body.get("off_peak_start")) or dt.time(22, 0),
            off_peak_end_time=_parse_time_hhmm(body.get("off_peak_end")) or dt.time(6, 0),
            off_peak_charge_only_enabled=bool(body.get("off_peak_charge_only", False)),
            climate_enabled=bool(body.get("climate_enabled", False)),
            temperature=float(body.get("temperature", 21.0)),
            temperature_unit=0,
            defrost=bool(body.get("defrost", False)),
        )
        return await _action(
            request, lambda vm, v: vm.schedule_charging_and_climate(v.id, opts)
        )

    async def handle_v2l_limit(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        limit = int(body.get("limit", 20))
        return await _action(
            request, lambda vm, v: vm.set_vehicle_to_load_discharge_limit(v.id, limit)
        )

    async def handle_windows(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        opts = WindowRequestOptions(
            front_left=int(body.get("front_left", 0)),
            front_right=int(body.get("front_right", 0)),
            back_left=int(body.get("back_left", 0)),
            back_right=int(body.get("back_right", 0)),
        )
        return await _action(request, lambda vm, v: vm.set_windows_state(v.id, opts))

    async def handle_hazard(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        with_horn = bool(body.get("horn", False))
        if with_horn:
            return await _action(request, lambda vm, v: vm.start_hazard_lights_and_horn(v.id))
        return await _action(request, lambda vm, v: vm.start_hazard_lights(v.id))

    async def handle_valet(request: web.Request) -> web.Response:
        body = await request.json() if request.can_read_body else {}
        active = bool(body.get("active", True))
        if active:
            return await _action(request, lambda vm, v: vm.start_valet_mode(v.id))
        return await _action(request, lambda vm, v: vm.stop_valet_mode(v.id))

    app.router.add_get("/health", handle_health)
    app.router.add_post("/test-login", handle_test_login)
    app.router.add_get("/vehicles", handle_vehicles)
    app.router.add_get("/vehicles/{vin}/status", handle_status)
    app.router.add_post("/vehicles/{vin}/climate/start", handle_climate_start)
    app.router.add_post("/vehicles/{vin}/climate/stop", handle_climate_stop)
    app.router.add_post("/vehicles/{vin}/lock", handle_lock)
    app.router.add_post("/vehicles/{vin}/unlock", handle_unlock)
    app.router.add_post("/vehicles/{vin}/charge/start", handle_charge_start)
    app.router.add_post("/vehicles/{vin}/charge/stop", handle_charge_stop)
    app.router.add_post("/vehicles/{vin}/charge/limits", handle_charge_limits)
    app.router.add_post("/vehicles/{vin}/charge/current", handle_charge_current)
    app.router.add_post("/vehicles/{vin}/charge/port", handle_charge_port)
    app.router.add_post("/vehicles/{vin}/charge/schedule", handle_charge_schedule)
    app.router.add_post("/vehicles/{vin}/v2l/limit", handle_v2l_limit)
    app.router.add_post("/vehicles/{vin}/windows", handle_windows)
    app.router.add_post("/vehicles/{vin}/hazard", handle_hazard)
    app.router.add_post("/vehicles/{vin}/valet", handle_valet)
    return app


def _load_and_delete_config(path: str) -> dict[str, Any]:
    p = Path(path)
    data = json.loads(p.read_text(encoding="utf-8"))
    try:
        p.unlink()
    except OSError:
        pass
    return data


def main() -> int:
    parser = argparse.ArgumentParser(description="KHG EV Jeedom Daemon")
    parser.add_argument("--config", required=True, help="Path to 0600 JSON config file")
    parser.add_argument("--pid", required=True, help="Path to PID file")
    args = parser.parse_args()

    cfg = _load_and_delete_config(args.config)
    pid_path = Path(args.pid)
    pid_path.parent.mkdir(parents=True, exist_ok=True)
    pid_path.write_text(str(os.getpid()), encoding="utf-8")

    service = DaemonService(cfg)
    app = create_app(service)

    loop = asyncio.new_event_loop()
    asyncio.set_event_loop(loop)

    def _shutdown(*_args: Any) -> None:
        LOG.info("Shutdown signal received.")
        loop.stop()

    signal.signal(signal.SIGTERM, _shutdown)
    signal.signal(signal.SIGINT, _shutdown)

    LOG.info(
        "Starting KHG EV daemon on 127.0.0.1:%s (region=%s, brand=%s)",
        service.port,
        service.region_code,
        service.brand_code,
    )
    try:
        web.run_app(app, host="127.0.0.1", port=service.port, print=None, handle_signals=True)
    finally:
        try:
            pid_path.unlink(missing_ok=True)
        except OSError:
            pass
    return 0


if __name__ == "__main__":
    sys.exit(main())
