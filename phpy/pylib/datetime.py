MINYEAR = 1
MAXYEAR = 9999


def _pad(value, width):
    text = str(abs(int(value)))
    while len(text) < width:
        text = '0' + text
    if value < 0:
        return '-' + text
    return text


def _check_date(year, month, day):
    year = int(year)
    month = int(month)
    day = int(day)
    if year < MINYEAR or year > MAXYEAR:
        raise ValueError
    if month < 1 or month > 12:
        raise ValueError
    max_day = _days_in_month(year, month)
    if day < 1 or day > max_day:
        raise ValueError
    return year, month, day


def _check_time(hour, minute, second, microsecond=0):
    hour = int(hour)
    minute = int(minute)
    second = int(second)
    microsecond = int(microsecond)
    if hour < 0 or hour > 23:
        raise ValueError
    if minute < 0 or minute > 59:
        raise ValueError
    if second < 0 or second > 59:
        raise ValueError
    if microsecond < 0 or microsecond > 999999:
        raise ValueError
    return hour, minute, second, microsecond


def _is_leap(year):
    return year % 4 == 0 and (year % 100 != 0 or year % 400 == 0)


def _days_in_month(year, month):
    if month == 2:
        if _is_leap(year):
            return 29
        return 28
    if month in (1, 3, 5, 7, 8, 10, 12):
        return 31
    return 30


def _date_to_ordinal(year, month, day):
    y = year - 1
    n = y * 365 + y // 4 - y // 100 + y // 400
    m = 1
    while m < month:
        n += _days_in_month(year, m)
        m += 1
    return n + day


def _date_from_ordinal(n):
    year = 1
    while True:
        days = 366 if _is_leap(year) else 365
        if n <= days:
            break
        n -= days
        year += 1
    month = 1
    while True:
        days = _days_in_month(year, month)
        if n <= days:
            return year, month, n
        n -= days
        month += 1


def _timestamp(year, month, day, hour=0, minute=0, second=0):
    return __phpy_php('mktime', hour, minute, second, month, day, year)


def _date_iso(year, month, day):
    return _pad(year, 4) + '-' + _pad(month, 2) + '-' + _pad(day, 2)


def _date_from_timestamp(ts, utc=False):
    if utc:
        text = __phpy_php('gmdate', 'Y n j G i s', int(ts))
        parts = __phpy_php('explode', ' ', text)
        return (
            int(parts[0]), int(parts[1]), int(parts[2]),
            int(parts[3]), int(parts[4]), int(parts[5]),
        )
    data = __phpy_php('getdate', int(ts))
    return (
        data['year'], data['mon'], data['mday'],
        data['hours'], data['minutes'], data['seconds'],
    )


def _datetime_from_micro_timestamp(total_us):
    sec = total_us // 1000000
    micro = total_us - sec * 1000000
    y, m, d, h, mi, s = _date_from_timestamp(sec)
    return _make_datetime(y, m, d, h, mi, s, micro)


def _make_date(year, month, day):
    return date(year, month, day)


def _make_time(hour=0, minute=0, second=0, microsecond=0):
    return time(hour, minute, second, microsecond)


def _make_datetime(year, month, day, hour=0, minute=0, second=0, microsecond=0):
    return datetime(year, month, day, hour, minute, second, microsecond)


class timedelta:
    def __init__(self, days=0, seconds=0, microseconds=0, milliseconds=0, minutes=0, hours=0, weeks=0):
        total_us = float(microseconds)
        total_us += float(milliseconds) * 1000
        total_us += float(seconds) * 1000000
        total_us += float(minutes) * 60 * 1000000
        total_us += float(hours) * 3600 * 1000000
        total_us += float(days) * 86400 * 1000000
        total_us += float(weeks) * 7 * 86400 * 1000000
        self._microseconds = total_us
        self.days = total_us // 86400000000
        rem = total_us - self.days * 86400000000
        self.seconds = rem // 1000000
        self.microseconds = rem - self.seconds * 1000000

    def total_seconds(self):
        return self._microseconds / 1000000

    def __eq__(self, other):
        return self._microseconds == other._microseconds

    def __lt__(self, other):
        return self._microseconds < other._microseconds

    def __le__(self, other):
        return self._microseconds <= other._microseconds

    def __gt__(self, other):
        return self._microseconds > other._microseconds

    def __ge__(self, other):
        return self._microseconds >= other._microseconds

    def __add__(self, other):
        if isinstance(other, timedelta):
            return timedelta(microseconds=self._microseconds + other._microseconds)
        return NotImplemented

    def __sub__(self, other):
        if isinstance(other, timedelta):
            return timedelta(microseconds=self._microseconds - other._microseconds)
        return NotImplemented

    def __neg__(self):
        return timedelta(microseconds=-self._microseconds)

    def __repr__(self):
        return 'datetime.timedelta(days=' + repr(self.days) + ', seconds=' + repr(self.seconds) + ', microseconds=' + repr(self.microseconds) + ')'


def _date_today():
    return date.fromtimestamp(__phpy_php('time'))


def _date_fromtimestamp(timestamp):
    y, m, d, h, mi, s = _date_from_timestamp(timestamp)
    return _make_date(y, m, d)


def _date_fromordinal(ordinal):
    y, m, d = _date_from_ordinal(int(ordinal))
    return _make_date(y, m, d)


def _date_fromisoformat(date_string):
    parts = __phpy_php('explode', '-', date_string)
    if len(parts) != 3:
        raise ValueError
    return _make_date(int(parts[0]), int(parts[1]), int(parts[2]))


def _datetime_now(tz=None):
    return datetime.fromtimestamp(__phpy_php('microtime', True))


def _datetime_utcnow():
    return datetime.utcfromtimestamp(__phpy_php('microtime', True))


def _datetime_fromtimestamp(timestamp, tz=None):
    y, m, d, h, mi, s = _date_from_timestamp(timestamp)
    micro = int((timestamp - int(timestamp)) * 1000000)
    return _make_datetime(y, m, d, h, mi, s, micro)


def _datetime_utcfromtimestamp(timestamp):
    y, m, d, h, mi, s = _date_from_timestamp(timestamp, True)
    micro = int((timestamp - int(timestamp)) * 1000000)
    return _make_datetime(y, m, d, h, mi, s, micro)


def _datetime_combine(date_obj, time_obj):
    return _make_datetime(date_obj.year, date_obj.month, date_obj.day, time_obj.hour, time_obj.minute, time_obj.second, time_obj.microsecond)


def _datetime_fromisoformat(date_string):
    sep = 'T'
    if __phpy_php('strpos', date_string, 'T') == False:
        sep = ' '
    parts = __phpy_php('explode', sep, date_string)
    d = _date_fromisoformat(parts[0])
    if len(parts) == 1:
        return _make_datetime(d.year, d.month, d.day)
    tparts = __phpy_php('explode', ':', parts[1])
    second = 0
    micro = 0
    if len(tparts) > 2:
        sec_parts = __phpy_php('explode', '.', tparts[2])
        second = int(sec_parts[0])
        if len(sec_parts) > 1:
            micro = int((sec_parts[1] + '000000')[0:6])
    return _make_datetime(d.year, d.month, d.day, int(tparts[0]), int(tparts[1]), second, micro)


class date:
    def __init__(self, year, month, day):
        year, month, day = _check_date(year, month, day)
        self.year = year
        self.month = month
        self.day = day

    @classmethod
    def today(cls):
        return _date_today()

    @classmethod
    def fromtimestamp(cls, timestamp):
        return _date_fromtimestamp(timestamp)

    @classmethod
    def fromordinal(cls, ordinal):
        return _date_fromordinal(ordinal)

    @classmethod
    def fromisoformat(cls, date_string):
        return _date_fromisoformat(date_string)

    def _key(self):
        return (self.year, self.month, self.day)

    def toordinal(self):
        return _date_to_ordinal(self.year, self.month, self.day)

    def weekday(self):
        return (self.toordinal() - 1) % 7

    def isoweekday(self):
        return self.weekday() + 1

    def isoformat(self):
        return _date_iso(self.year, self.month, self.day)

    def ctime(self):
        return __phpy_php('date', 'D M d 00:00:00 Y', _timestamp(self.year, self.month, self.day))

    def strftime(self, format):
        return __phpy_php('strftime', format, _timestamp(self.year, self.month, self.day))

    def replace(self, year=None, month=None, day=None):
        if year is None:
            year = self.year
        if month is None:
            month = self.month
        if day is None:
            day = self.day
        return _make_date(year, month, day)

    def __eq__(self, other):
        return self._key() == other._key()

    def __lt__(self, other):
        return self._key() < other._key()

    def __le__(self, other):
        return self._key() <= other._key()

    def __gt__(self, other):
        return self._key() > other._key()

    def __ge__(self, other):
        return self._key() >= other._key()

    def __add__(self, other):
        if isinstance(other, timedelta):
            return _make_date(*_date_from_ordinal(self.toordinal() + other.days))
        return NotImplemented

    def __sub__(self, other):
        if isinstance(other, timedelta):
            return _make_date(*_date_from_ordinal(self.toordinal() - other.days))
        if isinstance(other, date):
            return timedelta(days=self.toordinal() - other.toordinal())
        return NotImplemented

    def __str__(self):
        return self.isoformat()

    def __repr__(self):
        return 'datetime.date(' + repr(self.year) + ', ' + repr(self.month) + ', ' + repr(self.day) + ')'


class time:
    def __init__(self, hour=0, minute=0, second=0, microsecond=0):
        hour, minute, second, microsecond = _check_time(hour, minute, second, microsecond)
        self.hour = hour
        self.minute = minute
        self.second = second
        self.microsecond = microsecond

    def _key(self):
        return (self.hour, self.minute, self.second, self.microsecond)

    def isoformat(self, timespec='auto'):
        out = _pad(self.hour, 2) + ':' + _pad(self.minute, 2) + ':' + _pad(self.second, 2)
        if self.microsecond != 0 or timespec == 'microseconds':
            out += '.' + _pad(self.microsecond, 6)
        return out

    def replace(self, hour=None, minute=None, second=None, microsecond=None):
        if hour is None:
            hour = self.hour
        if minute is None:
            minute = self.minute
        if second is None:
            second = self.second
        if microsecond is None:
            microsecond = self.microsecond
        return _make_time(hour, minute, second, microsecond)

    def strftime(self, format):
        return __phpy_php('strftime', format, _timestamp(1970, 1, 1, self.hour, self.minute, self.second))

    def __eq__(self, other):
        return self._key() == other._key()

    def __lt__(self, other):
        return self._key() < other._key()

    def __le__(self, other):
        return self._key() <= other._key()

    def __gt__(self, other):
        return self._key() > other._key()

    def __ge__(self, other):
        return self._key() >= other._key()

    def __str__(self):
        return self.isoformat()

    def __repr__(self):
        return 'datetime.time(' + repr(self.hour) + ', ' + repr(self.minute) + ', ' + repr(self.second) + ', ' + repr(self.microsecond) + ')'


class datetime(date):
    def __init__(self, year, month, day, hour=0, minute=0, second=0, microsecond=0):
        year, month, day = _check_date(year, month, day)
        hour, minute, second, microsecond = _check_time(hour, minute, second, microsecond)
        self.year = year
        self.month = month
        self.day = day
        self.hour = hour
        self.minute = minute
        self.second = second
        self.microsecond = microsecond

    @classmethod
    def today(cls):
        return _datetime_now()

    @classmethod
    def now(cls, tz=None):
        return _datetime_now(tz)

    @classmethod
    def utcnow(cls):
        return _datetime_utcnow()

    @classmethod
    def fromtimestamp(cls, timestamp, tz=None):
        return _datetime_fromtimestamp(timestamp, tz)

    @classmethod
    def utcfromtimestamp(cls, timestamp):
        return _datetime_utcfromtimestamp(timestamp)

    @classmethod
    def combine(cls, date_obj, time_obj):
        return _datetime_combine(date_obj, time_obj)

    @classmethod
    def fromisoformat(cls, date_string):
        return _datetime_fromisoformat(date_string)

    def _key(self):
        return (self.year, self.month, self.day, self.hour, self.minute, self.second, self.microsecond)

    def date(self):
        return _make_date(self.year, self.month, self.day)

    def time(self):
        return _make_time(self.hour, self.minute, self.second, self.microsecond)

    def timetuple(self):
        import time as _time
        return _time.localtime(self.timestamp())

    def timestamp(self):
        return _timestamp(self.year, self.month, self.day, self.hour, self.minute, self.second) + self.microsecond / 1000000

    def isoformat(self, sep='T', timespec='auto'):
        return _date_iso(self.year, self.month, self.day) + sep + self.time().isoformat(timespec)

    def ctime(self):
        return __phpy_php('date', 'D M d H:i:s Y', int(self.timestamp()))

    def strftime(self, format):
        return __phpy_php('strftime', format, int(self.timestamp()))

    def replace(self, year=None, month=None, day=None, hour=None, minute=None, second=None, microsecond=None):
        if year is None:
            year = self.year
        if month is None:
            month = self.month
        if day is None:
            day = self.day
        if hour is None:
            hour = self.hour
        if minute is None:
            minute = self.minute
        if second is None:
            second = self.second
        if microsecond is None:
            microsecond = self.microsecond
        return _make_datetime(year, month, day, hour, minute, second, microsecond)

    def __add__(self, other):
        if isinstance(other, timedelta):
            total_us = int(_timestamp(self.year, self.month, self.day, self.hour, self.minute, self.second)) * 1000000
            total_us += self.microsecond + other._microseconds
            return _datetime_from_micro_timestamp(total_us)
        return NotImplemented

    def __sub__(self, other):
        if isinstance(other, timedelta):
            total_us = int(_timestamp(self.year, self.month, self.day, self.hour, self.minute, self.second)) * 1000000
            total_us += self.microsecond - other._microseconds
            return _datetime_from_micro_timestamp(total_us)
        if isinstance(other, datetime):
            left = int(_timestamp(self.year, self.month, self.day, self.hour, self.minute, self.second)) * 1000000 + self.microsecond
            right = int(_timestamp(other.year, other.month, other.day, other.hour, other.minute, other.second)) * 1000000 + other.microsecond
            return timedelta(microseconds=left - right)
        return NotImplemented

    def __str__(self):
        return self.isoformat(' ')

    def __repr__(self):
        return 'datetime.datetime(' + repr(self.year) + ', ' + repr(self.month) + ', ' + repr(self.day) + ', ' + repr(self.hour) + ', ' + repr(self.minute) + ', ' + repr(self.second) + ', ' + repr(self.microsecond) + ')'


timedelta.min = timedelta(days=-999999999)
timedelta.max = timedelta(days=999999999, hours=23, minutes=59, seconds=59, microseconds=999999)
timedelta.resolution = timedelta(microseconds=1)
date.min = date(MINYEAR, 1, 1)
date.max = date(MAXYEAR, 12, 31)
date.resolution = timedelta(days=1)
datetime.min = datetime(MINYEAR, 1, 1)
datetime.max = datetime(MAXYEAR, 12, 31, 23, 59, 59, 999999)
datetime.resolution = timedelta(microseconds=1)
time.min = time(0, 0, 0)
time.max = time(23, 59, 59, 999999)
time.resolution = timedelta(microseconds=1)

date.today = staticmethod(_date_today)
date.fromtimestamp = staticmethod(_date_fromtimestamp)
date.fromordinal = staticmethod(_date_fromordinal)
date.fromisoformat = staticmethod(_date_fromisoformat)
datetime.today = staticmethod(_datetime_now)
datetime.now = staticmethod(_datetime_now)
datetime.utcnow = staticmethod(_datetime_utcnow)
datetime.fromtimestamp = staticmethod(_datetime_fromtimestamp)
datetime.utcfromtimestamp = staticmethod(_datetime_utcfromtimestamp)
datetime.combine = staticmethod(_datetime_combine)
datetime.fromisoformat = staticmethod(_datetime_fromisoformat)
