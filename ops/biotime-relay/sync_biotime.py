#!/usr/bin/env python3
"""
NAVER LINE Dubai BioTime 9.5 -> Cloud HRMS Outbound Relay Template.

IMPORTANT: Validate the live Dubai BioTime 9.5 API / database endpoint, credentials,
and ZKTeco BioPro SA40 serial numbers on site before enabling this relay in production.
The Dubai BioTime server must NOT be exposed inbound to the public internet.
"""

from __future__ import annotations

import json
import os
import urllib.request
from datetime import datetime, timedelta


BIOTIME_API_URL = os.environ.get("BIOTIME_API_URL", "http://127.0.0.1:8080/iclock/api/transactions/")
BIOTIME_API_TOKEN = os.environ.get("BIOTIME_API_TOKEN", "")
HRMS_PUSH_URL = os.environ.get("HRMS_PUSH_URL", "https://hrms-api.example.com/api/v1/attendance/biotime-push")
HRMS_BEARER_TOKEN = os.environ.get("HRMS_BEARER_TOKEN", "")


def fetch_biotime_transactions(since_dubai: str) -> list[dict]:
    req = urllib.request.Request(f"{BIOTIME_API_URL}?start_time={since_dubai}")
    if BIOTIME_API_TOKEN:
        req.add_header("Authorization", f"Token {BIOTIME_API_TOKEN}")
    with urllib.request.urlopen(req, timeout=30) as resp:
        payload = json.loads(resp.read().decode("utf-8"))
    rows = payload.get("data", payload.get("results", []))
    punches = []
    for row in rows:
        punches.append({
            "pin_or_code": str(row.get("emp_code", "")).strip(),
            "punch_time_dubai": str(row.get("punch_time", "")).strip(),
            "device_sn": str(row.get("terminal_sn", "BIOTIME-RELAY")).strip(),
            "punch_state": str(row.get("punch_state_display", "unknown")).lower(),
        })
    return [p for p in punches if p["pin_or_code"] and p["punch_time_dubai"]]


def push_to_hrms(punches: list[dict]) -> dict:
    body = json.dumps({"punches": punches}).encode("utf-8")
    req = urllib.request.Request(HRMS_PUSH_URL, data=body, method="POST")
    req.add_header("Content-Type", "application/json")
    req.add_header("Accept", "application/json")
    req.add_header("Authorization", f"Bearer {HRMS_BEARER_TOKEN}")
    with urllib.request.urlopen(req, timeout=30) as resp:
        return json.loads(resp.read().decode("utf-8"))


if __name__ == "__main__":
    if not HRMS_BEARER_TOKEN:
        raise SystemExit("Set HRMS_BEARER_TOKEN and validate BIOTIME_API_URL before running.")
    since = (datetime.now() - timedelta(hours=24)).strftime("%Y-%m-%d %H:%M:%S")
    batch = fetch_biotime_transactions(since)
    if batch:
        print(json.dumps(push_to_hrms(batch), indent=2))
    else:
        print("No new punches found.")
