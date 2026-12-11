"""Compatibility helpers for HTTP regression tests on the Python 3.6 hosting runtime."""
import os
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
