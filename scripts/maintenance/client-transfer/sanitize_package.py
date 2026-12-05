"""Make a sanitized lab copy of a SEO-OPS ClientTransfer package (Checkpoint F).

The source ZIP is opened read-only and never modified. The copy:
  - drops WordPress bridge credentials from sites[].portable_meta
    (same keys as TransferSecretPolicy::SITE_SECRET_META_KEYS);
  - drops credential-like keys from site_services[].settings
    (same patterns as TransferSecretPolicy::SECRET_KEY_PATTERNS);
  - drops password / token columns from users records if present;
  - rewrites sha256/bytes of every changed part in manifest.json.
Only counts are reported; secret values are never printed or written to the report.

Usage: python -I sanitize_package.py <source.zip> <out.zip> [--report out.json]
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import sys
import zipfile

SITE_SECRET_META_KEYS = ("seo_read_token", "seo_migration_token", "seo_sync_callback_secret")
SECRET_KEY_PATTERNS = [re.compile(p, re.I) for p in (
    r"(^|[_.\-])(password|passwd|pwd)($|[_.\-])",
    r"(^|[_.\-])secret(s)?($|[_.\-])",
    r"(^|[_.\-])token(s)?($|[_.\-])",
    r"(^|[_.\-])(api|access|private|secret|service|client|license|signing)[_.\-]?key($|[_.\-])",
    r"^key$",
    r"(^|[_.\-])apikey($|[_.\-])",
    r"(^|[_.\-])auth(orization)?($|[_.\-])",
    r"(^|[_.\-])(credential|credentials|cookie|session_id|bearer|oauth|refresh)($|[_.\-])",
    r"(^|[_.\-])(client_secret|webhook_secret)($|[_.\-])",
)]
USER_SECRET_FIELDS = ("password", "remember_token", "api_token", "two_factor_secret", "two_factor_recovery_codes")


def is_secret_key(key: str) -> bool:
    return any(p.search(key) for p in SECRET_KEY_PATTERNS)


def strip_settings(value, counter: list[int]):
    if isinstance(value, dict):
        out = {}
        for k, v in value.items():
            if isinstance(k, str) and is_secret_key(k):
                counter[0] += 1
                continue
            out[k] = strip_settings(v, counter)
        return out
    if isinstance(value, list):
        return [strip_settings(v, counter) for v in value]
    return value


def sanitize_record(dataset: str, rec: dict, stats: dict) -> bool:
    changed = False
    if dataset == "sites" and isinstance(rec.get("portable_meta"), dict):
        for k in SITE_SECRET_META_KEYS:
            if k in rec["portable_meta"]:
                if rec["portable_meta"][k] not in (None, ""):
                    stats["site_bridge_credentials_removed"] += 1
                del rec["portable_meta"][k]
                changed = True
    elif dataset == "site_services" and isinstance(rec.get("settings"), (dict, list)):
        n = [0]
        rec["settings"] = strip_settings(rec["settings"], n)
        if n[0]:
            stats["site_service_setting_keys_removed"] += n[0]
            changed = True
    elif dataset == "users":
        for f in USER_SECRET_FIELDS:
            if f in rec:
                del rec[f]
                stats["user_secret_fields_removed"] += 1
                changed = True
    return changed


def sha256_file(path: str) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as fh:
        for chunk in iter(lambda: fh.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("source")
    ap.add_argument("out")
    ap.add_argument("--report")
    a = ap.parse_args()
    src, out = os.path.abspath(a.source), os.path.abspath(a.out)
    if src == out:
        sys.exit("out must differ from source")
    if os.path.exists(out):
        sys.exit(f"refusing to overwrite existing {out}")

    source_sha = sha256_file(src)
    stats = {"site_bridge_credentials_removed": 0, "site_service_setting_keys_removed": 0,
             "user_secret_fields_removed": 0, "parts_rewritten": 0}
    with zipfile.ZipFile(src, "r") as zin:
        manifest = json.loads(zin.read("manifest.json").decode("utf-8"))
        targets = {}  # part file -> (dataset, part dict)
        for ds_key, ds in (manifest.get("datasets") or {}).items():
            if ds_key in ("sites", "site_services", "users"):
                for part in ds.get("parts") or []:
                    targets[part["file"]] = (ds_key, part)

        tmp = out + ".partial"
        with zipfile.ZipFile(tmp, "w", compression=zipfile.ZIP_DEFLATED, allowZip64=True) as zout:
            for info in zin.infolist():
                if info.filename == "manifest.json":
                    continue
                if info.filename in targets:
                    ds_key, part = targets[info.filename]
                    lines, changed = [], False
                    for raw in zin.read(info.filename).decode("utf-8").splitlines():
                        if not raw.strip():
                            continue
                        rec = json.loads(raw)
                        changed |= sanitize_record(ds_key, rec, stats)
                        lines.append(json.dumps(rec, ensure_ascii=False, separators=(",", ":")))
                    if changed:
                        data = ("\n".join(lines) + "\n").encode("utf-8")
                        part["sha256"], part["bytes"] = hashlib.sha256(data).hexdigest(), len(data)
                        stats["parts_rewritten"] += 1
                        zout.writestr(info.filename, data)
                        continue
                with zin.open(info) as fin, zout.open(info.filename, "w", force_zip64=True) as fout:
                    while chunk := fin.read(1 << 20):
                        fout.write(chunk)
            source = manifest.setdefault("source", {})
            source["sanitized_copy"] = {"source_sha256": source_sha, "policy": "lab_secrets_removed"}
            zout.writestr("manifest.json", json.dumps(manifest, ensure_ascii=False, indent=4))
    os.replace(tmp, out)

    if sha256_file(src) != source_sha:
        sys.exit("source changed during sanitize (unexpected)")
    report = {"source_sha256": source_sha, "out_sha256": sha256_file(out), **stats}
    if a.report:
        with open(a.report, "w", encoding="utf-8") as fh:
            json.dump(report, fh, indent=2)
    print(json.dumps(report, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
