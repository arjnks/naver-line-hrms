#!/usr/bin/env python3
"""
NAVER LINE Dubai BioTime 9.5 -> Cloud HRMS Outbound Relay (Python fallback).

Note: Windows setups should prefer biotime-relay.ps1 (native PowerShell, zero dependencies).
The Dubai BioTime server must NOT be exposed inbound to the public internet.
"""

from __future__ import annotations

import json
import os
import urllib.parse
import urllib.request
from datetime import datetime, timedelta


BIOTIME_URL = os.environ.get("BIOTIME_URL", "http://127.0.0.1:8081").rstrip("/")
BIOTIME_USERNAME = os.environ.get("BIOTIME_USERNAME", "")
BIOTIME_PASSWORD = os.environ.get("BIOTIME_PASSWORD", "")
HRMS_API_URL = os.environ.get("HRMS_API_URL", "https://naver-line-hrms-api.onrender.com/api/v1").rstrip("/")
HRMS_BEARER_TOKEN = os.environ.get("HRMS_BEARER_TOKEN", "")
SYNC_SINCE_DATE = os.environ.get("SYNC_SINCE_DATE", "2026-12-01")


def get_biotime_jwt() -> str:
    body = json.dumps({"username": BIOTIME_USERNAME, "password": BIOTIME_PASSWORD}).encode("utf-8")
    req = urllib.request.Request(f"{BIOTIME_URL}/jwt-api-token-auth/", data=body, method="POST")
    req.add_header("Content-Type", "application/json")
    with urllib.request.urlopen(req, timeout=20) as resp:
        return json.loads(resp.read().decode("utf-8"))["token"]


def fetch_biotime_transactions(since_dubai: str, jwt: str) -> list[dict]:
    punches: list[dict] = []
    page = 1
    encoded_since = urllib.parse.quote(since_dubai)
    while page <= 500:
        url = f"{BIOTIME_URL}/iclock/api/transactions/?start_time={encoded_since}&page={page}&page_size=200"
        req = urllib.request.Request(url)
        req.add_header("Content-Type", "application/json")
        req.add_header("Authorization", f"JWT {jwt}")
        with urllib.request.urlopen(req, timeout=30) as resp:
            payload = json.loads(resp.read().decode("utf-8"))
        rows = payload.get("data", [])
        if not rows:
            break
        for row in rows:
            pin = str(row.get("emp_code", "")).strip()
            punch_time = str(row.get("punch_time", "")).strip()
            if not pin or not punch_time or punch_time < f"{SYNC_SINCE_DATE} 00:00:00":
                continue
            punches.append({
                "external_id": str(row.get("id", "")),
                "pin_or_code": pin,
                "punch_time_dubai": punch_time,
                "device_sn": str(row.get("terminal_sn") or "BIOTIME-RELAY").strip(),
                "punch_state": str(row.get("punch_state_display") or "unknown").strip().lower(),
            })
        if not payload.get("next"):
            break
        page += 1
    return punches


def push_to_hrms(punches: list[dict]) -> dict:
    total = {"inserted": 0, "duplicates": 0, "days_processed": 0}
    for idx in range(0, len(punches), 250):
        chunk = punches[idx : idx + 250]
        body = json.dumps({"punches": chunk}).encode("utf-8")
        req = urllib.request.Request(f"{HRMS_API_URL}/attendance/biotime-push", data=body, method="POST")
        req.add_header("Content-Type", "application/json")
        req.add_header("Accept", "application/json")
        req.add_header("Authorization", f"Bearer {HRMS_BEARER_TOKEN}")
        with urllib.request.urlopen(req, timeout=60) as resp:
            res = json.loads(resp.read().decode("utf-8")).get("data", {})
            total["inserted"] += int(res.get("sync_log", {}).get("records_inserted", 0))
            total["duplicates"] += int(res.get("sync_log", {}).get("records_duplicate", 0))
            total["days_processed"] += int(res.get("days_processed", 0))
    return total


if __name__ == "__main__":
    if not HRMS_BEARER_TOKEN or not BIOTIME_USERNAME or not BIOTIME_PASSWORD:
        raise SystemExit("Set HRMS_BEARER_TOKEN, BIOTIME_USERNAME, and BIOTIME_PASSWORD before running.")
    floor = f"{SYNC_SINCE_DATE} 00:00:00"
    lookback = (datetime.now() - timedelta(hours=48)).strftime("%Y-%m-%d %H:%M:%S")
    since = max(floor, lookback)
    token = get_biotime_jwt()
    batch = fetch_biotime_transactions(since, token)
    print(json.dumps(push_to_hrms(batch), indent=2) if batch else "No new punches found.")
