"""OneApp / CCI authentication client for Kia & Hyundai Europe."""

from __future__ import annotations

import base64
import datetime as dt
import hashlib
import hmac
import json
import os
import re
import time
import uuid
from dataclasses import dataclass
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs, quote, urlparse

import requests
from Crypto.Cipher import PKCS1_v1_5
from Crypto.PublicKey import RSA

MOBILE_UA = (
    "Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 "
    "(KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36_CCS_APP_AOS"
)
FP_CLIENT_VERSION = "1.4.0"
FP_OS_CODE = "android"
FP_OS_VERSION = "14"
FP_DEVICE_MODEL = "SM-S918B"
FP_NOTIFICATION_PROVIDER = "FCM"
FP_USER_AGENT = "okhttp/4.12.0"

CCI_CLIENT_VERSION = "1.3.3"
LEGACY_USER_AGENT = "okhttp/3.12.0"
GATE_REJECTION_CODES = {9035, 9036, 9037}
DEFAULT_BUNDLE_PATH = "/tmp/jeedom/khgev/cci_bundle.json"


@dataclass(frozen=True)
class BrandConfig:
    brand: str
    login_form_host: str
    one_app_client_id: str
    one_app_redirect_uri: str
    cci_api_url: str
    package_id: str
    fp_client_name: str
    legacy_client_name: str
    legacy_os_version: str
    legacy_notif: str
    fp_key: str
    brand_label: str


BRAND_CONFIGS: dict[str, BrandConfig] = {
    "kia": BrandConfig(
        brand="kia",
        login_form_host="https://idpconnect-eu.kia.com",
        one_app_client_id="01b36c86-79e8-486c-8009-15f2ad88d670",
        one_app_redirect_uri="https://oneapp.kia.com/redirect",
        cci_api_url="https://cci-api-eu.kia.com",
        package_id="com.kia.oneapp.eu",
        fp_client_name="KiaEU",
        legacy_client_name="kia",
        legacy_os_version="27",
        legacy_notif="IOS_APPSTORE",
        fp_key="yb4Z1n2nlKeukNilE7QEdbKB34nStPVa",
        brand_label="kia",
    ),
    "hyundai": BrandConfig(
        brand="hyundai",
        login_form_host="https://idpconnect-eu.hyundai.com",
        one_app_client_id="4f4953b5-02e1-4dbc-8599-87e983ee1be5",
        one_app_redirect_uri="https://oneapp.hyundai.com/redirect",
        cci_api_url="https://cci-api-eu.hyundai.com",
        package_id="com.hyundai.oneapp.eu",
        fp_client_name="HyundaiEU",
        legacy_client_name="hyundai",
        legacy_os_version="18.7",
        legacy_notif="APNS",
        fp_key="OsZDfDuCyVXyfqjCoA2JbX2MrLpGwNBC",
        brand_label="hyundai",
    ),
}


def get_brand_config(brand: str) -> BrandConfig | None:
    return BRAND_CONFIGS.get(str(brand or "").strip().lower())


def _timezone_offset_str() -> str:
    now = dt.datetime.now().astimezone()
    offset = now.utcoffset() or dt.timedelta(0)
    total_minutes = int(offset.total_seconds() // 60)
    sign = "+" if total_minutes >= 0 else "-"
    abs_m = abs(total_minutes)
    return f"{sign}{abs_m // 60:02d}:{abs_m % 60:02d}"


def encrypt_password(n_b64: str, e_b64: str, password: str) -> str:
    """Encrypt plaintext password using RSA JWK (n, e) with PKCS#1 v1.5."""
    def _b64_to_int(val: str) -> int:
        padded = val + "=" * ((4 - len(val) % 4) % 4)
        return int.from_bytes(base64.urlsafe_b64decode(padded), "big")

    rsa_key = RSA.construct((_b64_to_int(n_b64), _b64_to_int(e_b64)))
    cipher = PKCS1_v1_5.new(rsa_key)
    return cipher.encrypt(password.encode("utf-8")).hex()


def build_fp_headers(
    cfg: BrandConfig, device_id: str, locale: str = "fr", body: str = ""
) -> dict[str, str]:
    """Build OneApp/CCI headers including HMAC-SHA256 X-Fingerprint."""
    lang = (locale or "fr")[:2]
    ts = str(int(time.time() * 1000))
    req_id = f"{os.urandom(12).hex().upper()}_{device_id.replace('-', '')}_AOS"
    headers = {
        "client-id": cfg.package_id,
        "client-name": cfg.fp_client_name,
        "client-version": FP_CLIENT_VERSION,
        "client-os-code": FP_OS_CODE,
        "client-os-version": FP_OS_VERSION,
        "client-device-id": device_id,
        "client-device-model": FP_DEVICE_MODEL,
        "client-notification-provider-type": FP_NOTIFICATION_PROVIDER,
        "locale": lang.upper(),
        "timezone": _timezone_offset_str(),
        "App-Request-Id": req_id,
        "X-Brand": cfg.brand_label,
        "X-Region": "eu",
        "User-Agent": FP_USER_AGENT,
        "Accept": "*/*",
        "Accept-Language": lang.lower(),
        "X-Timestamp": ts,
    }
    identity = (
        headers["client-id"]
        + headers["client-name"]
        + headers["client-version"]
        + headers["client-os-code"]
    )
    key = (identity + cfg.fp_key).encode("utf-8")
    body_clean = re.sub(r"[ \t\n\v\f\r]+", "", body or "")
    msg = (
        identity + headers["client-os-version"] + headers["X-Timestamp"] + body_clean
    ).encode("utf-8")
    headers["X-Fingerprint"] = hmac.new(key, msg, hashlib.sha256).hexdigest()
    return headers


def build_legacy_cci_headers(
    cfg: BrandConfig,
    device_id: str,
    locale: str = "fr",
    cci_access_token: str = "",
    non_ccs_token: str = "",
    exchangeable_token: str = "",
    content_type: str = "",
) -> dict[str, str]:
    lang = (locale or "fr")[:2]
    headers = {
        "client-id": cfg.package_id,
        "client-name": cfg.legacy_client_name,
        "client-version": CCI_CLIENT_VERSION,
        "client-os-code": "ios",
        "client-os-version": cfg.legacy_os_version,
        "client-device-id": device_id,
        "client-device-model": "iPhone",
        "client-notification-provider-type": cfg.legacy_notif,
        "locale": lang.upper(),
        "timezone": _timezone_offset_str(),
        "Accept": "application/json",
        "Accept-Language": lang.lower(),
        "User-Agent": LEGACY_USER_AGENT,
    }
    if non_ccs_token:
        headers["Authentication"] = non_ccs_token
    if cci_access_token:
        clean = re.sub(r"^Bearer\s+", "", str(cci_access_token), flags=re.I).strip()
        headers["authorization"] = f"Bearer {clean}"
    if exchangeable_token:
        headers["exchangeable-token"] = exchangeable_token
        headers["non-ccs-token"] = non_ccs_token or ""
    if content_type:
        headers["Content-Type"] = content_type
    return headers


def _is_gate_rejection(resp: requests.Response) -> bool:
    if resp.status_code < 400 or resp.status_code >= 500:
        return False
    try:
        data = resp.json()
        return int(data.get("code", -1)) in GATE_REJECTION_CODES
    except Exception:
        return False


def parse_ccs_expiry(expires_time: Any) -> int:
    now = int(time.time())
    try:
        val = int(float(expires_time))
    except (TypeError, ValueError):
        return now + 3600
    if now < val < now + 86400:
        return val
    if 60 < val <= 86400:
        return now + val
    return now + 3600


def load_bundle(bundle_path: str = DEFAULT_BUNDLE_PATH) -> dict[str, Any] | None:
    p = Path(bundle_path)
    if not p.exists():
        return None
    try:
        data = json.loads(p.read_text(encoding="utf-8"))
        return data if isinstance(data, dict) else None
    except Exception:
        return None


def save_bundle(bundle: dict[str, Any], bundle_path: str = DEFAULT_BUNDLE_PATH) -> None:
    p = Path(bundle_path)
    p.parent.mkdir(parents=True, exist_ok=True)
    tmp_p = p.with_suffix(".tmp")
    fd = os.open(tmp_p, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, "w", encoding="utf-8") as fh:
        json.dump(bundle, fh)
    os.chmod(tmp_p, 0o600)
    os.replace(tmp_p, p)


def _apply_token_response(
    bundle: dict[str, Any], data: dict[str, Any], set_cookie: str = ""
) -> dict[str, Any]:
    nxt = dict(bundle)
    mapping = {
        "accessToken": "cciAccessToken",
        "refreshToken": "refreshToken",
        "nonCcsToken": "nonCcsToken",
        "exchangeableAccessToken": "exchangeableToken",
        "exchangeableRefreshToken": "exchangeableRefreshToken",
        "nonCcsRefreshToken": "nonCcsRefreshToken",
        "idToken": "idToken",
    }
    for src_k, dst_k in mapping.items():
        if data.get(src_k):
            nxt[dst_k] = data[src_k]
    if set_cookie and "t=" in set_cookie:
        m = re.search(r"(?:^|;\s*)t=([^;]+)", set_cookie)
        if m and m.group(1):
            nxt["exchangeableToken"] = m.group(1)
    return nxt


def _exchange_auth_code(
    cfg: BrandConfig, device_id: str, code: str, language: str
) -> dict[str, Any]:
    encoded = quote(code, safe="")
    url = f"{cfg.cci_api_url}/auth/v1/token?code={encoded}"
    resp = requests.post(
        url, headers=build_fp_headers(cfg, device_id, language), timeout=20
    )
    if resp.status_code != 200 and _is_gate_rejection(resp):
        legacy_url = f"{cfg.cci_api_url}/domain/api/v1/auth/token?code={encoded}"
        resp = requests.post(
            legacy_url,
            headers=build_legacy_cci_headers(cfg, device_id, language),
            timeout=20,
        )
    if resp.status_code != 200:
        raise RuntimeError(f"CCI token exchange failed HTTP {resp.status_code}")
    return resp.json()


def _exchange_ccs_token(
    cfg: BrandConfig,
    bundle: dict[str, Any],
    language: str,
    bundle_path: str = DEFAULT_BUNDLE_PATH,
) -> dict[str, Any]:
    fp_headers = build_fp_headers(cfg, bundle["deviceId"], language)
    clean_cci = re.sub(
        r"^Bearer\s+", "", str(bundle.get("cciAccessToken", "")), flags=re.I
    ).strip()
    fp_headers["authorization"] = f"Bearer {clean_cci}"
    fp_headers["Authentication"] = bundle.get("nonCcsToken", "")
    if bundle.get("exchangeableToken"):
        fp_headers["exchangeable-token"] = bundle["exchangeableToken"]
        fp_headers["non-ccs-token"] = bundle.get("nonCcsToken", "")

    resp = requests.post(
        f"{cfg.cci_api_url}/auth/v1/token-exchange?serviceType=CCS",
        headers=fp_headers,
        timeout=20,
    )
    if resp.status_code != 200 and _is_gate_rejection(resp):
        resp = requests.post(
            f"{cfg.cci_api_url}/domain/api/v1/auth/token-exchange?serviceType=CCS",
            headers=build_legacy_cci_headers(
                cfg,
                bundle["deviceId"],
                language,
                bundle.get("cciAccessToken", ""),
                bundle.get("nonCcsToken", ""),
                bundle.get("exchangeableToken", ""),
            ),
            timeout=20,
        )
    if resp.status_code != 200:
        raise RuntimeError(f"CCS token exchange failed HTTP {resp.status_code}")

    ccs = resp.json()
    access_token = ccs.get("accessToken")
    if not access_token:
        raise RuntimeError("CCS token exchange returned no accessToken")

    expires_at = parse_ccs_expiry(ccs.get("expiresTime"))
    updated = dict(bundle)
    updated["accessToken"] = access_token
    updated["expiresAt"] = expires_at
    save_bundle(updated, bundle_path)
    return updated


def login_cci(
    brand: str,
    username: str,
    password: str,
    language: str = "fr",
    bundle_path: str = DEFAULT_BUNDLE_PATH,
) -> dict[str, Any]:
    """Authenticate via OneApp/CCI OAuth2 + RSA password encryption."""
    cfg = get_brand_config(brand)
    if cfg is None:
        raise ValueError(f"OneApp/CCI login not configured for brand '{brand}'")
    if not username or not password:
        raise ValueError("Username and password are required")

    sess = requests.Session()
    auth_url = (
        f"{cfg.login_form_host}/auth/api/v2/user/oauth2/authorize"
        f"?response_type=code&client_id={cfg.one_app_client_id}"
        f"&redirect_uri={quote(cfg.one_app_redirect_uri, safe='')}"
        f"&lang=en&state=ccsp&country=de"
    )
    auth_resp = sess.get(auth_url, headers={"User-Agent": MOBILE_UA}, timeout=20)
    if "abusing" in auth_resp.text.lower() or "/error?status=400" in auth_resp.url:
        raise RuntimeError("Authorize rejected as abusing request by WAF")
    if auth_resp.status_code >= 400:
        raise RuntimeError(f"Authorize failed HTTP {auth_resp.status_code}")

    cert_resp = sess.get(
        f"{cfg.login_form_host}/auth/api/v1/accounts/certs",
        headers={"User-Agent": MOBILE_UA, "Accept": "application/json"},
        timeout=20,
    )
    if cert_resp.status_code != 200:
        raise RuntimeError(f"Failed to fetch RSA certs HTTP {cert_resp.status_code}")
    jwk = cert_resp.json().get("retValue", {})
    if not jwk.get("n") or not jwk.get("e"):
        raise RuntimeError("Invalid RSA cert payload")

    encrypted_pw = encrypt_password(jwk["n"], jwk["e"], password)
    signin_resp = sess.post(
        f"{cfg.login_form_host}/auth/account/signin",
        headers={
            "Content-Type": "application/x-www-form-urlencoded",
            "User-Agent": MOBILE_UA,
        },
        data={
            "client_id": cfg.one_app_client_id,
            "encryptedPassword": "true",
            "password": encrypted_pw,
            "redirect_uri": cfg.one_app_redirect_uri,
            "scope": "",
            "nonce": "",
            "state": "ccsp",
            "username": username,
            "connector_session_key": "",
            "kid": jwk.get("kid", ""),
            "_csrf": "",
        },
        allow_redirects=False,
        timeout=20,
    )
    if signin_resp.status_code != 302 or not signin_resp.headers.get("Location"):
        raise RuntimeError(f"Signin failed HTTP {signin_resp.status_code}")

    loc = urlparse(signin_resp.headers["Location"])
    qs = parse_qs(loc.query)
    code_list = qs.get("code")
    if not code_list:
        if qs.get("error_description"):
            raise RuntimeError(f"Signin rejected: {qs['error_description'][0]}")
        if "/web/v1/user/authorization" in loc.path:
            raise RuntimeError(
                "Consent required: log in once via the official mobile app"
            )
        raise RuntimeError("Signin failed — check email and password")

    device_id = str(uuid.uuid4())
    cci = _exchange_auth_code(cfg, device_id, code_list[0], language)
    bundle = _apply_token_response(
        {
            "brand": cfg.brand,
            "deviceId": device_id,
            "accessToken": "",
            "expiresAt": 0,
            "refreshToken": "",
            "cciAccessToken": "",
            "exchangeableToken": "",
            "exchangeableRefreshToken": "",
            "nonCcsToken": "",
            "nonCcsRefreshToken": "",
            "idToken": "",
        },
        cci,
    )
    return _exchange_ccs_token(cfg, bundle, language, bundle_path)


def refresh_or_login_cci(
    brand: str,
    username: str,
    password: str,
    language: str = "fr",
    bundle_path: str = DEFAULT_BUNDLE_PATH,
) -> dict[str, Any]:
    """Return a fresh CCS token bundle, refreshing if possible or logging in."""
    cfg = get_brand_config(brand)
    if cfg is None:
        raise ValueError(f"OneApp/CCI login not configured for brand '{brand}'")

    bundle = load_bundle(bundle_path)
    if bundle and bundle.get("brand") == cfg.brand:
        now = int(time.time())
        if bundle.get("accessToken") and int(bundle.get("expiresAt", 0)) > now + 120:
            return bundle

        if bundle.get("cciAccessToken") and bundle.get("refreshToken"):
            clean_cci = re.sub(
                r"^Bearer\s+", "", str(bundle["cciAccessToken"]), flags=re.I
            ).strip()
            payload_str = json.dumps(
                {
                    "accessToken": clean_cci,
                    "refreshToken": bundle["refreshToken"],
                    "exchangeableAccessToken": bundle.get("exchangeableToken", ""),
                    "exchangeableRefreshToken": bundle.get(
                        "exchangeableRefreshToken", ""
                    ),
                    "nonCcsToken": bundle.get("nonCcsToken", ""),
                    "nonCcsRefreshToken": bundle.get("nonCcsRefreshToken", ""),
                    "idToken": bundle.get("idToken", ""),
                },
                separators=(",", ":"),
            )
            try:
                fp_headers = build_fp_headers(
                    cfg, bundle["deviceId"], language, payload_str
                )
                fp_headers["Content-Type"] = "application/json"
                resp = requests.post(
                    f"{cfg.cci_api_url}/auth/v2/token-refresh",
                    headers=fp_headers,
                    data=payload_str,
                    timeout=20,
                )
                if resp.status_code != 200 and _is_gate_rejection(resp):
                    resp = requests.post(
                        f"{cfg.cci_api_url}/domain/api/v2/auth/token-refresh",
                        headers=build_legacy_cci_headers(
                            cfg,
                            bundle["deviceId"],
                            language,
                            bundle.get("cciAccessToken", ""),
                            bundle.get("nonCcsToken", ""),
                            bundle.get("exchangeableToken", ""),
                            "application/json",
                        ),
                        data=payload_str,
                        timeout=20,
                    )
                if resp.status_code == 200:
                    updated = _apply_token_response(
                        bundle, resp.json(), resp.headers.get("Set-Cookie", "")
                    )
                    return _exchange_ccs_token(cfg, updated, language, bundle_path)
            except Exception:
                pass

    return login_cci(brand, username, password, language, bundle_path)
