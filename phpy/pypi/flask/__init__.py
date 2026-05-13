import php


def _to_text(value):
    if value is None:
        return ''
    if type(value) is str:
        return value
    return str(value)


def _normalize_methods(methods):
    if methods is None:
        return ('GET',)
    if type(methods) is str:
        return (methods.upper(),)
    return tuple([str(method).upper() for method in methods])


def _normalize_path(path):
    if not path:
        return '/'
    if path[0] != '/':
        return '/' + path
    return path


def _parse_headers(server):
    headers = {}
    for key in server:
        if key.startswith('HTTP_'):
            header = key[5:].replace('_', '-').lower().split('-')
            headers['-'.join([part[:1].upper() + part[1:] for part in header])] = server[key]
        elif key == 'CONTENT_TYPE':
            headers['Content-Type'] = server[key]
        elif key == 'CONTENT_LENGTH':
            headers['Content-Length'] = server[key]
    return headers


class Response:
    def __init__(self, body='', status=200, headers=None):
        self.body = _to_text(body)
        self.status = int(status)
        self.status_code = self.status
        self.headers = headers or {'Content-Type': 'text/html; charset=utf-8'}

    def set_data(self, body):
        self.body = _to_text(body)
        return self


class Request:
    def __init__(self, environ=None):
        environ = environ or {}
        if environ:
            server = environ.get('server', {})
            self.method = str(environ.get('method', 'GET')).upper()
            self.path = _normalize_path(environ.get('path', '/'))
            self.args = environ.get('query', {}) or {}
            self.form = environ.get('form', {}) or {}
            self.cookies = environ.get('cookies', {}) or {}
            self.files = environ.get('files', {}) or {}
            self.headers = environ.get('headers', {}) or {}
            self.data = _to_text(environ.get('body', ''))
            self.server = server
        else:
            server = php.server()
            self.server = server
            self.method = str(server.get('REQUEST_METHOD', 'GET')).upper()
            uri = str(server.get('REQUEST_URI', '/'))
            parsed = php.parse_url(uri) or {}
            path = _normalize_path(parsed.get('path', server.get('PATH_INFO', '/')))
            script_name = str(server.get('SCRIPT_NAME', ''))
            if script_name and path == script_name:
                path = '/'
            elif script_name and path.startswith(script_name + '/'):
                path = path[len(script_name):]
            self.path = _normalize_path(path)
            self.args = php.get() or {}
            self.form = php.post() or {}
            self.cookies = php.cookie() or {}
            self.files = php.files() or {}
            self.headers = _parse_headers(server)
            self.data = _to_text(php.input())
        self.json = self._parse_json()

    @classmethod
    def from_php(cls):
        return cls()

    def _parse_json(self):
        content_type = str(self.headers.get('Content-Type', '')).lower()
        if 'application/json' not in content_type:
            return None
        if self.data == '':
            return None
        try:
            return php.json_decode(self.data, True)
        except Exception:
            return None

    def get_json(self):
        return self.json


request = Request({
    'method': 'GET',
    'path': '/',
    'query': {},
    'form': {},
    'cookies': {},
    'files': {},
    'headers': {},
    'body': '',
})


def make_response(value, status=200, headers=None):
    if isinstance(value, Response):
        return value
    return Response(value, status, headers)


def jsonify(value, status=200):
    return Response(php.call('json_encode', value), status, {'Content-Type': 'application/json; charset=utf-8'})


def abort(status, body=''):
    return Response(body, status)


class Flask:
    def __init__(self, name=None):
        self.name = name
        self._routes = []

    def route(self, rule, methods=None):
        rule = _normalize_path(rule)
        allowed = _normalize_methods(methods)

        def decorator(fn):
            self._routes.append((rule, allowed, fn))
            return fn

        return decorator

    def add_url_rule(self, rule, endpoint=None, view_func=None, methods=None):
        if view_func is None:
            raise ValueError('view_func is required')
        self.route(rule, methods)(view_func)
        return view_func

    def dispatch(self, environ=None):
        req = Request(environ)
        request.method = req.method
        request.path = req.path
        request.args = req.args
        request.form = req.form
        request.cookies = req.cookies
        request.files = req.files
        request.headers = req.headers
        request.data = req.data
        request.server = req.server
        request.json = req.json

        matched = None
        path_matched = False
        for rule, methods, handler in self._routes:
            if rule != req.path:
                continue
            path_matched = True
            if req.method in methods:
                matched = handler
                break
        if matched is None:
            if path_matched:
                return Response('Method Not Allowed', 405)
            return Response('Not Found', 404)
        return make_response(matched())

    def run(self, environ=None):
        response = self.dispatch(environ)
        php.http_response_code(response.status)
        for name in response.headers:
            php.header(name + ': ' + _to_text(response.headers[name]))
        php.printf('%s', response.body)
        return response
