"""Compatibility helpers for HTTP regression tests on the Python 3.6 hosting runtime."""

import os
import re
import time
from datetime import date


def londonToday():
    """Use the host IANA timezone database, including UK daylight saving.

    Restore the original process timezone immediately. The HTTP tests run
    serially on Linux and the PHP subprocess has its own timezone settings.
    """
    previous = os.environ.get("TZ")
    try:
        os.environ["TZ"] = "Europe/London"
        time.tzset()
        now = time.localtime()
        return date(now.tm_year, now.tm_mon, now.tm_mday)
    finally:
        if previous is None:
            os.environ.pop("TZ", None)
        else:
            os.environ["TZ"] = previous
        time.tzset()


def legacyMemberColumnRemove(db, column):
    """Build an empty legacy fixture without requiring SQLite DROP COLUMN.

    Preserve the original table definition, constraints and explicit indexes.
    Only the two known nullable TEXT columns may be removed, before seeding.
    """
    if column not in ("form_answers", "member_since_date"):
        raise ValueError("Unexpected fixture column")
    if db.execute("SELECT COUNT(*) FROM membership_applications").fetchone()[0]:
        raise ValueError("Legacy fixture must be empty")
    schema = db.execute(
        "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'membership_applications'"
    ).fetchone()[0]
    schema, count = re.subn(r",\s*" + column + r"\s+TEXT(?=\s*[,)])", "", schema)
    if count != 1:
        raise ValueError("Expected one nullable legacy fixture column")
    indexes = db.execute(
        "SELECT sql FROM sqlite_master WHERE type = 'index' "
        "AND tbl_name = 'membership_applications' AND sql IS NOT NULL"
    ).fetchall()
    db.execute("DROP TABLE membership_applications")
    db.execute(schema)
    for (sql,) in indexes:
        db.execute(sql)
