#!/usr/bin/env python3
"""Generate a PostgreSQL baseline schema for one SEO-OPS connection (PG audit F01/F02).

Source: a MySQL database built from the project's own migrations (never production).
Reads information_schema through `docker exec <container> mysql` so no driver is needed;
the password is passed via MYSQL_PWD inside the container, never on the command line.

Output (one file per connection) contains, in order:
  1. helper functions (seo_phrase_key for keyword identity, F03 minimal fix)
  2. CREATE TABLE with Laravel-equivalent PG types (enum → varchar + CHECK, F02)
  3. data rows that migrations themselves insert (seed rows, minus excluded tables)
  4. indexes / unique constraints (FULLTEXT skipped and listed, prefix → full column)
  5. foreign keys
  6. the migrations table rows, so `migrate` treats the baseline as already run
  7. setval() for every serial column

Usage:
  MYSQL_PWD=... python generate_pg_baseline.py --container NAME --schema DB \
      --connection omi_seo_ai --out database/pg-baseline/omi_seo_ai.sql
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
import subprocess
import sys

# Tables whose migration-inserted rows are environment specific: the app bootstraps them.
EXCLUDED_DATA_TABLES = {"migrations", "services", "sessions", "cache", "cache_locks", "jobs", "failed_jobs", "job_batches"}

# Keyword identity (PG audit F03, section E): MySQL utf8mb4_unicode_ci compares
# case- and accent-insensitively but keeps đ ≠ d. A deterministic expression key
# reproduces exactly that for Vietnamese/Latin text: lower → NFD → drop combining
# marks (U+0300–U+036F). đ/Đ have no decomposition, so they stay distinct from d.
PHRASE_KEY_FUNCTION = r"""CREATE OR REPLACE FUNCTION seo_phrase_key(p text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $$ SELECT regexp_replace(normalize(lower(p), NFD), '[̀-ͯ]', '', 'g') $$;"""

# (table, column) whose unique index becomes UNIQUE (seo_phrase_key(column)).
PHRASE_KEY_UNIQUES = {("keywords", "phrase")}


def mysql_json(container: str, user: str, sql: str):
    env_flag = ["-e", f"MYSQL_PWD={os.environ.get('MYSQL_PWD', '')}"]
    cmd = ["docker", "exec", *env_flag, container, "mysql", f"-u{user}", "--default-character-set=utf8mb4", "-N", "-B", "--raw", "-e", sql]
    out = subprocess.run(cmd, capture_output=True, check=True).stdout.decode("utf-8").strip()
    return json.loads(out) if out and out != "NULL" else []


def q(name: str) -> str:
    return '"' + name.replace('"', '""') + '"'


def lit(value) -> str:
    if value is None:
        return "NULL"
    if isinstance(value, bool):
        return "true" if value else "false"
    if isinstance(value, (int, float)):
        return repr(value)
    if isinstance(value, (dict, list)):
        value = json.dumps(value, ensure_ascii=False, separators=(",", ":"))
    return "'" + str(value).replace("'", "''") + "'"


def constraint_name(name: str) -> str:
    """FK/CHECK names are scoped to their table in PG: only enforce the 63-byte limit."""
    if len(name.encode()) <= 63:
        return name
    return name[:54] + "_" + hashlib.sha1(name.encode()).hexdigest()[:8]


def pg_name(name: str, used: set[str], renames: list[str], table: str) -> str:
    """PG relation (index) names are unique per schema and limited to 63 bytes."""
    candidate = name
    if len(candidate.encode()) > 63:
        candidate = candidate[:54] + "_" + hashlib.sha1(name.encode()).hexdigest()[:8]
    if candidate in used:
        base = f"{table}_{name}"
        candidate = base if len(base.encode()) <= 63 else base[:54] + "_" + hashlib.sha1(base.encode()).hexdigest()[:8]
    if candidate != name:
        renames.append(f"{table}.{name} -> {candidate}")
    used.add(candidate)
    return candidate


def column_type(c: dict) -> tuple[str, str | None]:
    """Returns (pg type, check expression or None), mirroring Laravel's PG grammar."""
    dt = c["data_type"].lower()
    ct = c["column_type"].lower()
    auto = "auto_increment" in (c["extra"] or "").lower()
    if dt == "bigint":
        return ("bigserial" if auto else "bigint"), None
    if dt in ("int", "integer", "mediumint"):
        return ("serial" if auto else "integer"), None
    if dt == "smallint":
        return ("smallserial" if auto else "smallint"), None
    if dt == "tinyint":
        return ("boolean" if ct.startswith("tinyint(1)") else "smallint"), None
    if dt == "varchar":
        return f"varchar({c['character_maximum_length']})", None
    if dt == "char":
        return f"char({c['character_maximum_length']})", None
    if dt in ("text", "mediumtext", "longtext", "tinytext"):
        if (c["table_name"], c["column_name"]) in JSON_TEXT_COLUMNS:
            return "json", None
        return "text", None
    if dt == "json":
        return "json", None  # json (not jsonb) keeps text byte-identical, as Laravel's PG grammar does
    if dt in ("timestamp", "datetime"):
        p = c.get("datetime_precision") or 0
        return f"timestamp({p}) without time zone", None
    if dt == "date":
        return "date", None
    if dt == "time":
        return f"time({c.get('datetime_precision') or 0}) without time zone", None
    if dt == "decimal":
        return f"numeric({c['numeric_precision']}, {c['numeric_scale']})", None
    if dt in ("double", "float"):
        return "double precision", None
    if dt == "enum":
        values = [v.strip().strip("'").replace("''", "'") for v in ct[ct.index("(") + 1:ct.rindex(")")].split("','")]
        check = f"{q(c['column_name'])}::text IN ({', '.join(lit(v) for v in values)})"
        return "varchar(255)", check
    if dt in ("blob", "longblob", "mediumblob", "binary", "varbinary"):
        return "bytea", None
    if dt == "year":
        return "integer", None
    raise SystemExit(f"Unsupported MySQL type {dt} on {c['table_name']}.{c['column_name']}")


# Text columns always written as JSON and queried with Laravel JSON paths (->), which the
# PG grammar compiles to json operators without a cast (PG audit F26).
JSON_TEXT_COLUMNS = {("notifications", "data")}


def column_default(c: dict, pg_type: str) -> str | None:
    if "auto_increment" in (c["extra"] or "").lower():
        return None
    d = c["column_default"]
    if d is None:
        return None
    if "DEFAULT_GENERATED" in (c["extra"] or "") or d.upper().startswith("CURRENT_TIMESTAMP"):
        if d.upper().startswith("CURRENT_TIMESTAMP"):
            return "CURRENT_TIMESTAMP"
        raise SystemExit(f"Unsupported expression default {d!r} on {c['table_name']}.{c['column_name']}")
    if pg_type == "boolean":
        return "true" if d in ("1", "b'1'") else "false"
    if pg_type in ("bigint", "integer", "smallint", "double precision") or pg_type.startswith("numeric"):
        return d
    return lit(d)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--container", required=True)
    ap.add_argument("--user", default="root")
    ap.add_argument("--schema", required=True, help="MySQL database built from migrations")
    ap.add_argument("--connection", required=True, help="Laravel connection name (header only)")
    ap.add_argument("--out", required=True)
    args = ap.parse_args()
    s = args.schema.replace("'", "")

    tables = [t["t"] for t in mysql_json(args.container, args.user, f"SELECT JSON_ARRAYAGG(JSON_OBJECT('t', table_name)) FROM information_schema.tables WHERE table_schema='{s}' AND table_type='BASE TABLE'")]
    tables.sort()
    cols = mysql_json(args.container, args.user, f"""SELECT JSON_ARRAYAGG(JSON_OBJECT('table_name', table_name, 'column_name', column_name, 'pos', ordinal_position,
        'column_default', column_default, 'is_nullable', is_nullable, 'data_type', data_type, 'column_type', column_type,
        'character_maximum_length', character_maximum_length, 'numeric_precision', numeric_precision, 'numeric_scale', numeric_scale,
        'datetime_precision', datetime_precision, 'extra', extra)) FROM information_schema.columns WHERE table_schema='{s}'""")
    stats = mysql_json(args.container, args.user, f"""SELECT JSON_ARRAYAGG(JSON_OBJECT('table_name', table_name, 'index_name', index_name, 'non_unique', non_unique,
        'seq', seq_in_index, 'column_name', column_name, 'sub_part', sub_part, 'index_type', index_type, 'expression', expression))
        FROM information_schema.statistics WHERE table_schema='{s}'""")
    fks = mysql_json(args.container, args.user, f"""SELECT JSON_ARRAYAGG(JSON_OBJECT('table_name', k.table_name, 'name', k.constraint_name, 'column_name', k.column_name,
        'pos', k.ordinal_position, 'ref_table', k.referenced_table_name, 'ref_column', k.referenced_column_name,
        'update_rule', r.update_rule, 'delete_rule', r.delete_rule))
        FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
          ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name AND r.table_name = k.table_name
        WHERE k.table_schema='{s}' AND k.referenced_table_name IS NOT NULL""")

    by_table: dict[str, list[dict]] = {}
    for c in cols:
        by_table.setdefault(c["table_name"], []).append(c)

    out: list[str] = []
    notes: list[str] = []
    renames: list[str] = []
    used_names: set[str] = set()
    serials: list[tuple[str, str]] = []
    types: dict[tuple[str, str], str] = {}

    out.append(f"-- SEO-OPS PostgreSQL baseline for connection [{args.connection}]")
    out.append("-- Generated from a MySQL schema built by the project's migrations (not production).")
    out.append("-- Regenerate: scripts/maintenance/pg-baseline/generate_pg_baseline.py. Do not hand-edit.")
    out.append("SET client_encoding = 'UTF8';")
    out.append("SET standard_conforming_strings = on;")
    out.append("")
    out.append(PHRASE_KEY_FUNCTION)
    out.append("")

    for t in tables:
        lines = []
        checks = []
        for c in sorted(by_table.get(t, []), key=lambda r: r["pos"]):
            pg_type, check = column_type(c)
            types[(t, c["column_name"])] = pg_type
            if pg_type.endswith("serial"):
                serials.append((t, c["column_name"]))
            part = f"    {q(c['column_name'])} {pg_type}"
            default = column_default(c, pg_type)
            if default is not None:
                part += f" DEFAULT {default}"
            if c["is_nullable"] == "NO":
                part += " NOT NULL"
            lines.append(part)
            if check:
                checks.append((f"{t}_{c['column_name']}_check", check))
        for name, expr in checks:
            lines.append(f"    CONSTRAINT {q(constraint_name(name))} CHECK ({expr})")
        out.append(f"CREATE TABLE {q(t)} (\n" + ",\n".join(lines) + "\n);")
    out.append("")

    # Seed rows inserted by migrations.
    for t in tables:
        if t in EXCLUDED_DATA_TABLES:
            continue
        names = [c["column_name"] for c in sorted(by_table[t], key=lambda r: r["pos"])]
        obj = ", ".join(f"'{n}', `{n}`" for n in names)
        rows = mysql_json(args.container, args.user, f"SELECT JSON_ARRAYAGG(JSON_OBJECT({obj})) FROM `{s}`.`{t}`")
        for r in rows or []:
            vals = []
            for n in names:
                v = r.get(n)
                if types[(t, n)] == "boolean" and v is not None:
                    v = bool(int(v))
                vals.append(lit(v))
            out.append(f"INSERT INTO {q(t)} ({', '.join(q(n) for n in names)}) VALUES ({', '.join(vals)});")
        if rows:
            notes.append(f"seed rows: {t} = {len(rows)}")
    out.append("")

    # Indexes.
    idx: dict[tuple[str, str], list[dict]] = {}
    for st in stats:
        idx.setdefault((st["table_name"], st["index_name"]), []).append(st)
    for (t, name), parts in sorted(idx.items()):
        parts.sort(key=lambda p: p["seq"])
        if parts[0]["index_type"] in ("FULLTEXT", "SPATIAL"):
            notes.append(f"skipped {parts[0]['index_type']} index {t}.{name} (no runtime caller requires it on PG; see PG audit P3)")
            continue
        if any(p["expression"] for p in parts):
            notes.append(f"skipped functional index {t}.{name}")
            continue
        colnames = [p["column_name"] for p in parts]
        for p in parts:
            if p["sub_part"]:
                notes.append(f"prefix index {t}.{name}({p['column_name']}({p['sub_part']})) -> full column")
        if name == "PRIMARY":
            out.append(f"ALTER TABLE {q(t)} ADD PRIMARY KEY ({', '.join(q(c) for c in colnames)});")
            continue
        unique = int(parts[0]["non_unique"]) == 0
        if unique and len(colnames) == 1 and (t, colnames[0]) in PHRASE_KEY_UNIQUES:
            pgn = pg_name(name, used_names, renames, t)
            out.append(f"CREATE UNIQUE INDEX {q(pgn)} ON {q(t)} (seo_phrase_key({q(colnames[0])}));")
            notes.append(f"keyword identity: {t}.{name} -> UNIQUE (seo_phrase_key({colnames[0]}))")
            continue
        pgn = pg_name(name, used_names, renames, t)
        kind = "UNIQUE INDEX" if unique else "INDEX"
        out.append(f"CREATE {kind} {q(pgn)} ON {q(t)} ({', '.join(q(c) for c in colnames)});")
    out.append("")

    # Foreign keys.
    fkmap: dict[tuple[str, str], list[dict]] = {}
    for fk in fks or []:
        fkmap.setdefault((fk["table_name"], fk["name"]), []).append(fk)
    for (t, name), parts in sorted(fkmap.items()):
        parts.sort(key=lambda p: p["pos"])
        rule = lambda r: {"RESTRICT": "RESTRICT", "CASCADE": "CASCADE", "SET NULL": "SET NULL", "NO ACTION": "NO ACTION", "SET DEFAULT": "SET DEFAULT"}[r]
        out.append(
            f"ALTER TABLE {q(t)} ADD CONSTRAINT {q(constraint_name(name))} FOREIGN KEY ({', '.join(q(p['column_name']) for p in parts)}) "
            f"REFERENCES {q(parts[0]['ref_table'])} ({', '.join(q(p['ref_column']) for p in parts)}) "
            f"ON UPDATE {rule(parts[0]['update_rule'])} ON DELETE {rule(parts[0]['delete_rule'])};"
        )
    out.append("")

    # Migration ledger: the baseline counts as every migration up to its generation.
    migrations = mysql_json(args.container, args.user, f"SELECT JSON_ARRAYAGG(JSON_OBJECT('m', migration, 'b', batch)) FROM `{s}`.migrations")
    for m in sorted(migrations or [], key=lambda r: r["m"]):
        out.append(f"INSERT INTO \"migrations\" (\"migration\", \"batch\") VALUES ({lit(m['m'])}, 1);")
    out.append("")

    for t, c in serials:
        out.append(f"SELECT setval(pg_get_serial_sequence({lit(q(t))}, {lit(c)}), GREATEST(COALESCE((SELECT MAX({q(c)}) FROM {q(t)}), 0), 1), (SELECT MAX({q(c)}) FROM {q(t)}) IS NOT NULL);")

    header_notes = [f"-- note: {n}" for n in notes] + [f"-- renamed: {r}" for r in renames]
    body = "\n".join(out[:3] + header_notes + out[3:]) + "\n"
    os.makedirs(os.path.dirname(os.path.abspath(args.out)), exist_ok=True)
    with open(args.out, "w", encoding="utf-8", newline="\n") as fh:
        fh.write(body)
    print(f"{args.connection}: {len(tables)} tables, {len(migrations or [])} migrations, {len(notes)} notes, {len(renames)} renames -> {args.out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
