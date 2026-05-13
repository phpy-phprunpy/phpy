def _php(name, *args):
    return __phpy_php(name, *args)


def isset(value):
    return value is not None


def empty(value=None):
    return value is None or value is False or value == 0 or value == '' or value == '0' or value == [] or value == {}


def is_null(value):
    return value is None


def is_array(value):
    return _php('is_array', value)


def is_bool(value):
    return _php('is_bool', value)


def is_int(value):
    return _php('is_int', value)


def is_integer(value):
    return is_int(value)


def is_long(value):
    return is_int(value)


def is_float(value):
    return _php('is_float', value)


def is_double(value):
    return is_float(value)


def is_numeric(value):
    return _php('is_numeric', value)


def is_string(value):
    return _php('is_string', value)


def is_scalar(value):
    return _php('is_scalar', value)


def is_object(value):
    return _php('is_object', value)


def gettype(value):
    return _php('gettype', value)


def intval(value, base=10):
    return _php('intval', value, base)


def floatval(value):
    return _php('floatval', value)


def doubleval(value):
    return floatval(value)


def strval(value):
    return _php('strval', value)


def boolval(value):
    return _php('boolval', value)


def var_dump(*values):
    return _php('var_dump', *values)


def print_r(value, return_output=False):
    return _php('print_r', value, return_output)


def var_export(value, return_output=False):
    return _php('var_export', value, return_output)


def echo(*values):
    for value in values:
        _php('printf', '%s', value)
    return None


def printf(format, *values):
    return _php('printf', format, *values)


def sprintf(format, *values):
    return _php('sprintf', format, *values)


def phpinfo(flags=None):
    if flags is None:
        return _php('phpinfo')
    return _php('phpinfo', flags)


def defined(name):
    return _php('defined', name)


def constant(name):
    return _php('constant', name)


def strlen(value):
    return _php('strlen', value)


def mb_strlen(value, encoding=None):
    if encoding is None:
        return _php('mb_strlen', value)
    return _php('mb_strlen', value, encoding)


def strpos(haystack, needle, offset=0):
    return _php('strpos', haystack, needle, offset)


def stripos(haystack, needle, offset=0):
    return _php('stripos', haystack, needle, offset)


def strrpos(haystack, needle, offset=0):
    return _php('strrpos', haystack, needle, offset)


def strripos(haystack, needle, offset=0):
    return _php('strripos', haystack, needle, offset)


def strstr(haystack, needle, before_needle=False):
    return _php('strstr', haystack, needle, before_needle)


def strchr(haystack, needle, before_needle=False):
    return strstr(haystack, needle, before_needle)


def stristr(haystack, needle, before_needle=False):
    return _php('stristr', haystack, needle, before_needle)


def strrchr(haystack, needle):
    return _php('strrchr', haystack, needle)


def str_replace(search, replace, subject):
    return _php('str_replace', search, replace, subject)


def str_ireplace(search, replace, subject):
    return _php('str_ireplace', search, replace, subject)


def substr(string, offset, length=None):
    if length is None:
        return _php('substr', string, offset)
    return _php('substr', string, offset, length)


def substr_count(haystack, needle, offset=0, length=None):
    if length is None:
        return _php('substr_count', haystack, needle, offset)
    return _php('substr_count', haystack, needle, offset, length)


def substr_replace(string, replace, offset, length=None):
    if length is None:
        return _php('substr_replace', string, replace, offset)
    return _php('substr_replace', string, replace, offset, length)


def strtolower(value):
    return _php('strtolower', value)


def strtoupper(value):
    return _php('strtoupper', value)


def ucfirst(value):
    return _php('ucfirst', value)


def lcfirst(value):
    return _php('lcfirst', value)


def ucwords(value, separators=None):
    if separators is None:
        return _php('ucwords', value)
    return _php('ucwords', value, separators)


def trim(value, chars=None):
    if chars is None:
        return _php('trim', value)
    return _php('trim', value, chars)


def ltrim(value, chars=None):
    if chars is None:
        return _php('ltrim', value)
    return _php('ltrim', value, chars)


def rtrim(value, chars=None):
    if chars is None:
        return _php('rtrim', value)
    return _php('rtrim', value, chars)


def chop(value, chars=None):
    return rtrim(value, chars)


def addslashes(value):
    return _php('addslashes', value)


def stripslashes(value):
    return _php('stripslashes', value)


def quotemeta(value):
    return _php('quotemeta', value)


def htmlspecialchars(value):
    return _php('htmlspecialchars', value)


def htmlspecialchars_decode(value):
    return _php('htmlspecialchars_decode', value)


def htmlentities(value):
    return _php('htmlentities', value)


def html_entity_decode(value):
    return _php('html_entity_decode', value)


def strip_tags(value, allowable_tags=None):
    if allowable_tags is None:
        return _php('strip_tags', value)
    return _php('strip_tags', value, allowable_tags)


def explode(separator, string, limit=None):
    if limit is None:
        return _php('explode', separator, string)
    return _php('explode', separator, string, limit)


def implode(separator, array=None):
    if array is None:
        return _php('implode', separator)
    return _php('implode', separator, array)


def join(separator, array=None):
    return implode(separator, array)


def str_split(string, length=1):
    return _php('str_split', string, length)


def str_repeat(string, times):
    return _php('str_repeat', string, times)


def str_pad(string, length, pad_string=' ', pad_type=0):
    return _php('str_pad', string, length, pad_string, pad_type)


def strrev(string):
    return _php('strrev', string)


def wordwrap(string, width=75, break_string="\n", cut=False):
    return _php('wordwrap', string, width, break_string, cut)


def strcmp(string1, string2):
    return _php('strcmp', string1, string2)


def strcasecmp(string1, string2):
    return _php('strcasecmp', string1, string2)


def strnatcmp(string1, string2):
    return _php('strnatcmp', string1, string2)


def strnatcasecmp(string1, string2):
    return _php('strnatcasecmp', string1, string2)


def chr(codepoint):
    return _php('chr', codepoint)


def ord(character):
    return _php('ord', character)


def nl2br(string, use_xhtml=True):
    return _php('nl2br', string, use_xhtml)


def number_format(number, decimals=0, decimal_separator='.', thousands_separator=','):
    return _php('number_format', number, decimals, decimal_separator, thousands_separator)


def preg_quote(string, delimiter=None):
    if delimiter is None:
        return _php('preg_quote', string)
    return _php('preg_quote', string, delimiter)


def preg_replace(pattern, replacement, subject, limit=-1):
    return _php('preg_replace', pattern, replacement, subject, limit)


def preg_split(pattern, subject, limit=-1, flags=0):
    return _php('preg_split', pattern, subject, limit, flags)


def md5(value):
    return _php('md5', value)


def sha1(value):
    return _php('sha1', value)


def hash(algo, data, binary=False):
    return _php('hash', algo, data, binary)


def hash_hmac(algo, data, key, binary=False):
    return _php('hash_hmac', algo, data, key, binary)


def hash_equals(known_string, user_string):
    return _php('hash_equals', known_string, user_string)


def hash_algos():
    return _php('hash_algos')


def base64_encode(value):
    return _php('base64_encode', value)


def base64_decode(value, strict=False):
    return _php('base64_decode', value, strict)


def urlencode(value):
    return _php('urlencode', value)


def urldecode(value):
    return _php('urldecode', value)


def rawurlencode(value):
    return _php('rawurlencode', value)


def rawurldecode(value):
    return _php('rawurldecode', value)


def parse_url(url, component=None):
    if component is None:
        return _php('parse_url', url)
    return _php('parse_url', url, component)


def http_build_query(data, numeric_prefix='', arg_separator=None, encoding_type=1):
    if arg_separator is None:
        return _php('http_build_query', data, numeric_prefix)
    return _php('http_build_query', data, numeric_prefix, arg_separator, encoding_type)


def json_encode(value, flags=0, depth=512):
    return _php('json_encode', value, flags, depth)


def json_decode(value, associative=False, depth=512, flags=0):
    return _php('json_decode', value, associative, depth, flags)


def json_last_error():
    return _php('json_last_error')


def json_last_error_msg():
    return _php('json_last_error_msg')


def serialize(value):
    return _php('serialize', value)


def unserialize(value):
    return _php('unserialize', value)


def count(value):
    return _php('count', value)


def sizeof(value):
    return count(value)


def in_array(needle, haystack, strict=False):
    return _php('in_array', needle, haystack, strict)


def array_search(needle, haystack, strict=False):
    return _php('array_search', needle, haystack, strict)


def array_key_exists(key, array):
    return _php('array_key_exists', key, array)


def array_keys(array):
    return _php('array_keys', array)


def array_values(array):
    return _php('array_values', array)


def array_change_key_case(array, case=0):
    return _php('array_change_key_case', array, case)


def array_chunk(array, length, preserve_keys=False):
    return _php('array_chunk', array, length, preserve_keys)


def array_column(array, column_key, index_key=None):
    if index_key is None:
        return _php('array_column', array, column_key)
    return _php('array_column', array, column_key, index_key)


def array_combine(keys, values):
    return _php('array_combine', keys, values)


def array_count_values(array):
    return _php('array_count_values', array)


def array_diff(array, *arrays):
    return _php('array_values', _php('array_diff', array, *arrays))


def array_diff_assoc(array, *arrays):
    return _php('array_diff_assoc', array, *arrays)


def array_fill(start_index, count, value):
    return _php('array_fill', start_index, count, value)


def array_flip(array):
    return _php('array_flip', array)


def array_intersect(array, *arrays):
    return _php('array_values', _php('array_intersect', array, *arrays))


def array_intersect_assoc(array, *arrays):
    return _php('array_intersect_assoc', array, *arrays)


def array_merge(*arrays):
    return _php('array_merge', *arrays)


def array_pad(array, length, value):
    return _php('array_pad', array, length, value)


def array_product(array):
    return _php('array_product', array)


def array_rand(array, num=1):
    return _php('array_rand', array, num)


def array_replace(array, *replacements):
    return _php('array_replace', array, *replacements)


def array_slice(array, offset, length=None):
    if length is None:
        return _php('array_slice', array, offset)
    return _php('array_slice', array, offset, length)


def array_reverse(array, preserve_keys=False):
    return _php('array_reverse', array, preserve_keys)


def array_unique(array):
    return _php('array_values', _php('array_unique', array))


def array_sum(array):
    return _php('array_sum', array)


def array_push(array, *values):
    for value in values:
        array.append(value)
    return len(array)


def array_pop(array):
    return array.pop()


def array_shift(array):
    value = array[0]
    del array[0]
    return value


def array_unshift(array, *values):
    i = 0
    for value in values:
        array.insert(i, value)
        i += 1
    return len(array)


def sort(array):
    array.sort()
    return True


def rsort(array):
    array.sort(reverse=True)
    return True


def range(start, end, step=1):
    return _php('range', start, end, step)


def abs(value):
    return _php('abs', value)


def ceil(value):
    return _php('ceil', value)


def floor(value):
    return _php('floor', value)


def round(value, precision=0, mode=None):
    if mode is None:
        return _php('round', value, precision)
    return _php('round', value, precision, mode)


def max(*values):
    return _php('max', *values)


def min(*values):
    return _php('min', *values)


def pi():
    return _php('pi')


def pow(base, exp):
    return _php('pow', base, exp)


def sqrt(value):
    return _php('sqrt', value)


def exp(value):
    return _php('exp', value)


def log(value, base=None):
    if base is None:
        return _php('log', value)
    return _php('log', value, base)


def log10(value):
    return _php('log10', value)


def sin(value):
    return _php('sin', value)


def cos(value):
    return _php('cos', value)


def tan(value):
    return _php('tan', value)


def asin(value):
    return _php('asin', value)


def acos(value):
    return _php('acos', value)


def atan(value):
    return _php('atan', value)


def atan2(y, x):
    return _php('atan2', y, x)


def deg2rad(value):
    return _php('deg2rad', value)


def rad2deg(value):
    return _php('rad2deg', value)


def fmod(x, y):
    return _php('fmod', x, y)


def intdiv(dividend, divisor):
    return _php('intdiv', dividend, divisor)


def is_finite(value):
    return _php('is_finite', value)


def is_infinite(value):
    return _php('is_infinite', value)


def is_nan(value):
    return _php('is_nan', value)


def rand(min=None, max=None):
    if min is None and max is None:
        return _php('rand')
    return _php('rand', min, max)


def mt_rand(min=None, max=None):
    if min is None and max is None:
        return _php('mt_rand')
    return _php('mt_rand', min, max)


def getrandmax():
    return _php('getrandmax')


def mt_getrandmax():
    return _php('mt_getrandmax')


def random_int(min, max):
    return _php('random_int', min, max)


def time():
    return _php('time')


def microtime(as_float=False):
    return _php('microtime', as_float)


def date(format, timestamp=None):
    if timestamp is None:
        return _php('date', format)
    return _php('date', format, timestamp)


def gmdate(format, timestamp=None):
    if timestamp is None:
        return _php('gmdate', format)
    return _php('gmdate', format, timestamp)


def strtotime(datetime, base_timestamp=None):
    if base_timestamp is None:
        return _php('strtotime', datetime)
    return _php('strtotime', datetime, base_timestamp)


def mktime(hour=0, minute=0, second=0, month=1, day=1, year=None):
    if year is None:
        return _php('mktime', hour, minute, second, month, day)
    return _php('mktime', hour, minute, second, month, day, year)


def basename(path, suffix=''):
    return _php('basename', path, suffix)


def dirname(path, levels=1):
    return _php('dirname', path, levels)


def pathinfo(path, options=None):
    if options is None:
        return _php('pathinfo', path)
    return _php('pathinfo', path, options)


def realpath(path):
    return _php('realpath', path)


def file_exists(path):
    return _php('file_exists', path)


def is_file(path):
    return _php('is_file', path)


def is_dir(path):
    return _php('is_dir', path)


def is_readable(path):
    return _php('is_readable', path)


def is_writable(path):
    return _php('is_writable', path)


def filesize(path):
    return _php('filesize', path)


def filemtime(path):
    return _php('filemtime', path)


def getenv(name=None, local_only=False):
    if name is None:
        return _php('getenv')
    return _php('getenv', name, local_only)


def putenv(setting):
    return _php('putenv', setting)


def superglobal(name, key=None, default=None):
    if key is None:
        return _php('__phpy_web_superglobal', name)
    return _php('__phpy_web_superglobal', name, key, default)


def server(key=None, default=None):
    return superglobal('SERVER', key, default)


def get(key=None, default=None):
    return superglobal('GET', key, default)


def post(key=None, default=None):
    return superglobal('POST', key, default)


def cookie(key=None, default=None):
    return superglobal('COOKIE', key, default)


def request(key=None, default=None):
    return superglobal('REQUEST', key, default)


def files(key=None, default=None):
    return superglobal('FILES', key, default)


def env(key=None, default=None):
    return superglobal('ENV', key, default)


def input():
    return _php('__phpy_web_input')


def header(line, replace=True, response_code=None):
    if response_code is None:
        return _php('__phpy_web_header', line, replace)
    return _php('__phpy_web_header', line, replace, response_code)


def headers_sent():
    return _php('__phpy_web_headers_sent')


def headers_list():
    return _php('__phpy_web_headers_list')


def http_response_code(code=None):
    if code is None:
        return _php('__phpy_web_http_response_code')
    return _php('__phpy_web_http_response_code', code)


def call(name, *args):
    return _php(name, *args)
