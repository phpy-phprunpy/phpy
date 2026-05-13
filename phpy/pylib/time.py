timezone = 0
altzone = 0
daylight = 0
tzname = ('UTC', 'UTC')


class struct_time:
    def __init__(self, values):
        self._items = list(values)
        self.tm_year = self._items[0]
        self.tm_mon = self._items[1]
        self.tm_mday = self._items[2]
        self.tm_hour = self._items[3]
        self.tm_min = self._items[4]
        self.tm_sec = self._items[5]
        self.tm_wday = self._items[6]
        self.tm_yday = self._items[7]
        self.tm_isdst = self._items[8]

    def __len__(self):
        return 9

    def __getitem__(self, index):
        return self._items[index]

    def __iter__(self):
        return iter(self._items)

    def __eq__(self, other):
        return tuple(self._items) == tuple(other)

    def __repr__(self):
        names = (
            'tm_year', 'tm_mon', 'tm_mday',
            'tm_hour', 'tm_min', 'tm_sec',
            'tm_wday', 'tm_yday', 'tm_isdst',
        )
        parts = []
        for i in range(9):
            parts.append(names[i] + '=' + repr(self._items[i]))
        return 'time.struct_time(' + ', '.join(parts) + ')'


def _data(secs=None, utc=False):
    if secs is None:
        secs = time()
    if utc:
        return __phpy_php('getdate', int(secs))
    return __phpy_php('getdate', int(secs))


def _from_data(data):
    # PHP getdate(): wday is Sunday=0; Python struct_time: Monday=0.
    wday = (data['wday'] + 6) % 7
    return struct_time((
        data['year'],
        data['mon'],
        data['mday'],
        data['hours'],
        data['minutes'],
        data['seconds'],
        wday,
        data['yday'] + 1,
        0,
    ))


def _timestamp_from_tuple(t):
    return __phpy_php(
        'mktime',
        int(t[3]),
        int(t[4]),
        int(t[5]),
        int(t[1]),
        int(t[2]),
        int(t[0]),
    )


def _php_parse_format(format):
    replacements = {
        '%Y': 'Y',
        '%y': 'y',
        '%m': 'm',
        '%d': 'd',
        '%H': 'H',
        '%M': 'i',
        '%S': 's',
    }
    out = format
    for key in replacements:
        out = __phpy_php('str_replace', key, replacements[key], out)
    return out


def time():
    return __phpy_php('microtime', True)


def time_ns():
    return int(time() * 1000000000)


def monotonic():
    return time()


def monotonic_ns():
    return time_ns()


def perf_counter():
    return time()


def perf_counter_ns():
    return time_ns()


def process_time():
    return time()


def process_time_ns():
    return time_ns()


def localtime(secs=None):
    return _from_data(_data(secs, False))


def gmtime(secs=None):
    if secs is None:
        secs = time()
    text = __phpy_php('gmdate', 'Y n j G i s w z', int(secs))
    parts = __phpy_php('explode', ' ', text)
    wday = (int(parts[6]) + 6) % 7
    return struct_time((
        int(parts[0]),
        int(parts[1]),
        int(parts[2]),
        int(parts[3]),
        int(parts[4]),
        int(parts[5]),
        wday,
        int(parts[7]) + 1,
        0,
    ))


def mktime(t):
    return _timestamp_from_tuple(t)


def sleep(seconds):
    __phpy_php('usleep', int(seconds * 1000000))


def strftime(format, t=None):
    if t is None:
        t = localtime()
    return __phpy_php('strftime', format, _timestamp_from_tuple(t))


def strptime(string, format):
    data = __phpy_php('date_parse_from_format', _php_parse_format(format), string)
    if data['error_count'] != 0:
        raise ValueError
    return struct_time((
        data['year'],
        data['month'],
        data['day'],
        data['hour'],
        data['minute'],
        data['second'],
        int(__phpy_php('date', 'N', _timestamp_from_tuple((
            data['year'], data['month'], data['day'],
            data['hour'], data['minute'], data['second'],
            0, 0, 0,
        )))) - 1,
        int(__phpy_php('date', 'z', _timestamp_from_tuple((
            data['year'], data['month'], data['day'],
            data['hour'], data['minute'], data['second'],
            0, 0, 0,
        )))) + 1,
        0,
    ))


def asctime(t=None):
    if t is None:
        t = localtime()
    return strftime('%a %b %d %H:%M:%S %Y', t)


def ctime(secs=None):
    if secs is None:
        secs = time()
    return asctime(localtime(secs))
