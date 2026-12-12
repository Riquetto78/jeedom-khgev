"""Pure serialization helpers for hyundai-kia-connect-api Vehicle objects."""

from __future__ import annotations

import datetime as dt
from typing import Any


def _kj_to_kwh(val: Any) -> float | None:
    if val is None:
        return None
    try:
        return round(float(val) / 3600.0, 2)
    except (TypeError, ValueError):
        return None


def _round_num(val: Any, digits: int = 2) -> float | None:
    if val is None:
        return None
    try:
        return round(float(val), digits)
    except (TypeError, ValueError):
        return None


def _to_bool(val: Any) -> bool | None:
    if val is None:
        return None
    return bool(val)


def _to_iso(val: Any) -> str | None:
    if val is None:
        return None
    if isinstance(val, dt.datetime):
        return val.isoformat()
    if isinstance(val, dt.time):
        return val.strftime("%H:%M")
    return str(val)


def _ccs2_hm(hour: Any, minute: Any) -> str | None:
    """Format CCS2 integer (Hour, Min) pair as HH:MM."""
    if hour is None or minute is None:
        return None
    try:
        h = int(hour)
        m = int(minute)
    except (TypeError, ValueError):
        return None
    if 0 <= h <= 23 and 0 <= m <= 59:
        return f"{h:02d}:{m:02d}"
    return None


_CCS2_DAYS = [
    ("Mon", "Lun"),
    ("Tue", "Mar"),
    ("Wed", "Mer"),
    ("Thu", "Jeu"),
    ("Fri", "Ven"),
    ("Sat", "Sam"),
    ("Sun", "Dim"),
]
_IDX_DAYS = {1: "Lun", 2: "Mar", 3: "Mer", 4: "Jeu", 5: "Ven", 6: "Sam", 0: "Dim"}


def _format_departure_days(idx_list: Any, ccs2_sched: dict[str, Any]) -> str | None:
    """Return French short day names joined by '/' (e.g. 'Lun/Mer/Ven')."""
    if isinstance(idx_list, list) and idx_list:
        order = [1, 2, 3, 4, 5, 6, 0]
        try:
            s = {int(x) for x in idx_list}
            labels = [_IDX_DAYS[d] for d in order if d in s]
            if labels:
                return "/".join(labels)
        except (TypeError, ValueError):
            pass
    if isinstance(ccs2_sched, dict) and ccs2_sched:
        labels = [fr for key, fr in _CCS2_DAYS if ccs2_sched.get(key)]
        if labels:
            return "/".join(labels)
    return None


def _compute_breakdown(
    driving_wh: float,
    climate_wh: float,
    electronics_wh: float,
    battery_care_wh: float,
    total_wh: float,
    regen_wh: float,
    distance_km: float,
    **extra: Any,
) -> dict[str, Any]:
    denom = total_wh if total_wh and total_wh > 0 else (
        driving_wh + climate_wh + electronics_wh + battery_care_wh
    )

    def _pct(part: float) -> float:
        if not denom or denom <= 0:
            return 0.0
        return round((part / denom) * 100.0, 1)

    res: dict[str, Any] = {
        "distance_km": round(distance_km, 2),
        "total_wh": round(total_wh, 1),
        "driving_wh": round(driving_wh, 1),
        "climate_wh": round(climate_wh, 1),
        "electronics_wh": round(electronics_wh, 1),
        "battery_care_wh": round(battery_care_wh, 1),
        "regen_wh": round(regen_wh, 1),
        "driving_pct": _pct(driving_wh),
        "climate_pct": _pct(climate_wh),
        "electronics_pct": _pct(electronics_wh),
        "battery_care_pct": _pct(battery_care_wh),
    }
    res.update(extra)
    return res


def serialize_energy_breakdown(daily_stats: list[Any] | None) -> dict[str, Any]:
    """Compute latest-day and 30-day cumulative breakdown in Wh and %."""
    if not daily_stats:
        return {"latest_day": None, "cumulated_30d": None}

    sorted_stats = sorted(
        daily_stats,
        key=lambda d: getattr(d, "date", None) or dt.datetime.min,
        reverse=True,
    )
    latest = sorted_stats[0]
    latest_date = getattr(latest, "date", None)
    latest_date_str = (
        latest_date.strftime("%Y-%m-%d")
        if isinstance(latest_date, dt.datetime)
        else (str(latest_date) if latest_date else None)
    )
    latest_day = _compute_breakdown(
        float(getattr(latest, "engine_consumption", 0) or 0),
        float(getattr(latest, "climate_consumption", 0) or 0),
        float(getattr(latest, "onboard_electronics_consumption", 0) or 0),
        float(getattr(latest, "battery_care_consumption", 0) or 0),
        float(getattr(latest, "total_consumed", 0) or 0),
        float(getattr(latest, "regenerated_energy", 0) or 0),
        float(getattr(latest, "distance", 0) or 0),
        date=latest_date_str,
    )

    sum_driving = sum(float(getattr(d, "engine_consumption", 0) or 0) for d in sorted_stats)
    sum_climate = sum(float(getattr(d, "climate_consumption", 0) or 0) for d in sorted_stats)
    sum_elec = sum(
        float(getattr(d, "onboard_electronics_consumption", 0) or 0)
        for d in sorted_stats
    )
    sum_care = sum(float(getattr(d, "battery_care_consumption", 0) or 0) for d in sorted_stats)
    sum_total = sum(float(getattr(d, "total_consumed", 0) or 0) for d in sorted_stats)
    sum_regen = sum(float(getattr(d, "regenerated_energy", 0) or 0) for d in sorted_stats)
    sum_dist = sum(float(getattr(d, "distance", 0) or 0) for d in sorted_stats)

    cumulated_30d = _compute_breakdown(
        sum_driving,
        sum_climate,
        sum_elec,
        sum_care,
        sum_total,
        sum_regen,
        sum_dist,
        days_count=len(sorted_stats),
    )
    return {"latest_day": latest_day, "cumulated_30d": cumulated_30d}


def _nested_get(data: Any, *keys: str) -> Any:
    cur = data
    for k in keys:
        if not isinstance(cur, dict):
            return None
        cur = cur.get(k)
    return cur


def serialize_vehicle_summary(v: Any) -> dict[str, Any]:
    eng = getattr(v, "engine_type", None)
    return {
        "id": getattr(v, "id", None),
        "vin": getattr(v, "VIN", None),
        "name": getattr(v, "name", None),
        "model": getattr(v, "model", None),
        "year": getattr(v, "year", None),
        "registration_date": _to_iso(getattr(v, "registration_date", None)),
        "engine_type": getattr(eng, "name", str(eng)) if eng is not None else None,
        "ccs2": bool(getattr(v, "ccu_ccs2_protocol_support", 0)),
    }


def serialize_vehicle_state(v: Any) -> dict[str, Any]:
    raw_data = getattr(v, "data", None) or {}
    # Extract CCS2 FuelSystem.AverageFuelEconomy if present (kWh/100km)
    avg_econ = _nested_get(
        raw_data, "vehicleStatus", "Drivetrain", "FuelSystem", "AverageFuelEconomy"
    ) or _nested_get(raw_data, "Drivetrain", "FuelSystem", "AverageFuelEconomy") or {}

    pwr_30d_wh_km = getattr(v, "power_consumption_30d", None)
    pwr_30d_kwh_100 = (
        round(float(pwr_30d_wh_km) / 10.0, 1)
        if pwr_30d_wh_km is not None
        else None
    )

    lat = _round_num(getattr(v, "location_latitude", None), 6)
    lon = _round_num(getattr(v, "location_longitude", None), 6)

    # CCS2 fallback: hyundai_kia_connect_api leaves Reservation times as TODO
    res = _nested_get(raw_data, "Green", "Reservation") or {}
    dep = res.get("Departure") or {}
    sched1 = dep.get("Schedule1") or {}
    sched2 = dep.get("Schedule2") or {}
    off_peak = res.get("OffPeakTime") or {}

    first_dep_time = _to_iso(getattr(v, "ev_first_departure_time", None)) or _ccs2_hm(
        sched1.get("Hour"), sched1.get("Min")
    )
    first_dep_days = _format_departure_days(
        getattr(v, "ev_first_departure_days", None), sched1
    )
    second_dep_time = _to_iso(getattr(v, "ev_second_departure_time", None)) or _ccs2_hm(
        sched2.get("Hour"), sched2.get("Min")
    )
    second_dep_days = _format_departure_days(
        getattr(v, "ev_second_departure_days", None), sched2
    )
    off_peak_enabled = _to_bool(getattr(v, "ev_off_peak_charge_only_enabled", None))
    if off_peak_enabled is None and off_peak.get("Mode") is not None:
        try:
            off_peak_enabled = int(off_peak.get("Mode")) > 0
        except (TypeError, ValueError):
            off_peak_enabled = None
    off_peak_start = _to_iso(getattr(v, "ev_off_peak_start_time", None)) or _ccs2_hm(
        off_peak.get("StartHour"), off_peak.get("StartMin")
    )
    off_peak_end = _to_iso(getattr(v, "ev_off_peak_end_time", None)) or _ccs2_hm(
        off_peak.get("EndHour"), off_peak.get("EndMin")
    )

    return {
        "meta": serialize_vehicle_summary(v),
        "battery": {
            "hv_pct": getattr(v, "ev_battery_percentage", None),
            "remain_kwh": _kj_to_kwh(getattr(v, "ev_battery_remain", None)),
            "capacity_kwh": _kj_to_kwh(getattr(v, "ev_battery_capacity", None)),
            "soh_pct": _round_num(getattr(v, "ev_battery_soh_percentage", None), 1),
            "voltage": _round_num(getattr(v, "ev_battery_pack_voltage", None), 1),
            "temp_min": _round_num(getattr(v, "ev_battery_temperature_min", None), 1),
            "temp_max": _round_num(getattr(v, "ev_battery_temperature_max", None), 1),
            "water_temp": _round_num(getattr(v, "ev_battery_water_temperature", None), 1),
            "winter_mode": _to_bool(getattr(v, "ev_battery_winter_mode", None)),
            "precondition_enabled": _to_bool(
                getattr(v, "ev_battery_precondition_enabled", None)
            ),
            "heating_state": _to_bool(getattr(v, "ev_battery_heating_state", None)),
            "v12_pct": getattr(v, "car_battery_percentage", None),
        },
        "charging": {
            "is_charging": _to_bool(getattr(v, "ev_battery_is_charging", None)),
            "plugged_in_raw": getattr(v, "ev_battery_is_plugged_in", None),
            "is_plugged_in": bool(getattr(v, "ev_battery_is_plugged_in", 0)),
            "power_kw": _round_num(getattr(v, "ev_charging_power", None), 2),
            "current_level": getattr(v, "ev_charging_current", None),
            "limit_ac": getattr(v, "ev_charge_limits_ac", None),
            "limit_dc": getattr(v, "ev_charge_limits_dc", None),
            "target_range_ac": getattr(v, "ev_target_range_charge_AC", None),
            "target_range_dc": getattr(v, "ev_target_range_charge_DC", None),
            "v2l_limit": getattr(v, "ev_v2l_discharge_limit", None),
            "est_current_min": getattr(
                v, "ev_estimated_current_charge_duration", None
            ),
            "est_fast_min": getattr(v, "ev_estimated_fast_charge_duration", None),
            "est_station_min": getattr(v, "ev_estimated_station_charge_duration", None),
            "est_portable_min": getattr(
                v, "ev_estimated_portable_charge_duration", None
            ),
            "charge_port_open": _to_bool(
                getattr(v, "ev_charge_port_door_is_open", None)
            ),
            "first_departure_enabled": _to_bool(
                getattr(v, "ev_first_departure_enabled", None)
            ),
            "first_departure_time": first_dep_time,
            "first_departure_days": first_dep_days,
            "second_departure_enabled": _to_bool(
                getattr(v, "ev_second_departure_enabled", None)
            ),
            "second_departure_time": second_dep_time,
            "second_departure_days": second_dep_days,
            "off_peak_enabled": off_peak_enabled,
            "off_peak_start": off_peak_start,
            "off_peak_end": off_peak_end,
        },
        "driving": {
            "odometer": _round_num(getattr(v, "odometer", None), 1),
            "odometer_unit": getattr(v, "odometer_unit", "km"),
            "range_ev": _round_num(getattr(v, "ev_driving_range", None), 1),
            "range_total": _round_num(getattr(v, "total_driving_range", None), 1),
            "range_fuel": _round_num(getattr(v, "fuel_driving_range", None), 1),
            "fuel_level": getattr(v, "fuel_level", None),
            "engine_running": _to_bool(getattr(v, "engine_is_running", None)),
            "power_consumption_30d_kwh_100km": pwr_30d_kwh_100,
            "total_power_consumed_wh": getattr(v, "total_power_consumed", None),
            "total_power_regenerated_wh": getattr(v, "total_power_regenerated", None),
            "consumption_drive": _round_num(avg_econ.get("Drive"), 1),
            "consumption_after_charge": _round_num(avg_econ.get("AfterRefuel"), 1),
            "consumption_accumulated": _round_num(avg_econ.get("Accumulated"), 1),
        },
        "energy_breakdown": serialize_energy_breakdown(getattr(v, "daily_stats", None)),
        "climate": {
            "active": _to_bool(getattr(v, "air_control_is_on", None)),
            "temperature": _round_num(getattr(v, "air_temperature", None), 1),
            "defrost": _to_bool(getattr(v, "defrost_is_on", None)),
            "rear_window_heater": _to_bool(
                getattr(v, "back_window_heater_is_on", None)
            ),
            "side_mirror_heater": _to_bool(
                getattr(v, "side_mirror_heater_is_on", None)
            ),
            "steering_wheel_heater": _to_bool(
                getattr(v, "steering_wheel_heater_is_on", None)
            ),
            "seats": {
                "front_left": getattr(v, "front_left_seat_status", None),
                "front_right": getattr(v, "front_right_seat_status", None),
                "rear_left": getattr(v, "rear_left_seat_status", None),
                "rear_right": getattr(v, "rear_right_seat_status", None),
            },
        },
        "chassis": {
            "locked": _to_bool(getattr(v, "is_locked", None)),
            "hood_open": _to_bool(getattr(v, "hood_is_open", None)),
            "trunk_open": _to_bool(getattr(v, "trunk_is_open", None)),
            "doors": {
                "fl": _to_bool(getattr(v, "front_left_door_is_open", None)),
                "fr": _to_bool(getattr(v, "front_right_door_is_open", None)),
                "rl": _to_bool(getattr(v, "back_left_door_is_open", None)),
                "rr": _to_bool(getattr(v, "back_right_door_is_open", None)),
            },
            "windows": {
                "fl": _to_bool(getattr(v, "front_left_window_is_open", None)),
                "fr": _to_bool(getattr(v, "front_right_window_is_open", None)),
                "rl": _to_bool(getattr(v, "back_left_window_is_open", None)),
                "rr": _to_bool(getattr(v, "back_right_window_is_open", None)),
            },
            "sunroof_open": _to_bool(getattr(v, "sunroof_is_open", None)),
            "tires": {
                "all": _to_bool(getattr(v, "tire_pressure_all_warning_is_on", None)),
                "fl": _to_bool(
                    getattr(v, "tire_pressure_front_left_warning_is_on", None)
                ),
                "fr": _to_bool(
                    getattr(v, "tire_pressure_front_right_warning_is_on", None)
                ),
                "rl": _to_bool(
                    getattr(v, "tire_pressure_rear_left_warning_is_on", None)
                ),
                "rr": _to_bool(
                    getattr(v, "tire_pressure_rear_right_warning_is_on", None)
                ),
            },
            "washer_fluid_warning": _to_bool(
                getattr(v, "washer_fluid_warning_is_on", None)
            ),
            "brake_fluid_warning": _to_bool(
                getattr(v, "brake_fluid_warning_is_on", None)
            ),
            "smart_key_battery_warning": _to_bool(
                getattr(v, "smart_key_battery_warning_is_on", None)
            ),
            "valet_mode_active": _to_bool(getattr(v, "valet_mode_active", None)),
            "supports_valet_mode": _to_bool(getattr(v, "supports_valet_mode", None)),
            "supports_window_control": _to_bool(
                getattr(v, "supports_window_control", None)
            ),
        },
        "location": {
            "latitude": lat,
            "longitude": lon,
            "last_updated_at": _to_iso(getattr(v, "location_last_updated_at", None)),
        },
        "updated_at": _to_iso(getattr(v, "last_updated_at", None)),
    }
