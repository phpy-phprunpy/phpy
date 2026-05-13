import php


sep = '/'
altsep = '\\'
pathsep = ':'
curdir = '.'
pardir = '..'
extsep = '.'
linesep = '\n'
devnull = '/dev/null'


def _norm(pathname):
	return str(pathname).replace('\\', '/')


def _split(pathname):
	pathname = _norm(pathname)
	drive = ''
	tail = pathname
	if len(tail) >= 2 and tail[1] == ':':
		drive = tail[:2]
		tail = tail[2:]
	i = tail.rfind('/')
	if i < 0:
		return drive, '', tail
	head = tail[:i]
	name = tail[i + 1:]
	if head == '' and tail.startswith('/'):
		head = '/'
	return drive, head, name


def join(*parts):
	if len(parts) == 0:
		return ''
	out = _norm(parts[0])
	for part in parts[1:]:
		part = _norm(part)
		if part.startswith('/') or (len(part) >= 2 and part[1] == ':'):
			out = part
		elif out == '' or out.endswith('/'):
			out = out + part
		else:
			out = out + '/' + part
	return out


def dirname(pathname):
	drive, head, name = _split(pathname)
	if head == '':
		return drive
	return drive + head


def basename(pathname):
	return _split(pathname)[2]


def splitext(pathname):
	name = basename(pathname)
	i = name.rfind('.')
	if i <= 0:
		return (pathname, '')
	return (pathname[:len(pathname) - len(name) + i], name[i:])


def exists(pathname):
	return php.file_exists(pathname)


def isfile(pathname):
	return php.is_file(pathname)


def isdir(pathname):
	return php.is_dir(pathname)


def listdir(pathname):
	pattern = join(pathname, '*')
	files = php.call('glob', pattern) or []
	names = []
	for item in files:
		names.append(basename(item))
	return names


def walk(top, topdown=True):
	top = _norm(top)
	dirnames = []
	filenames = []
	for name in listdir(top):
		fullname = join(top, name)
		if isdir(fullname):
			dirnames.append(name)
		else:
			filenames.append(name)
	dirnames.sort()
	filenames.sort()
	rows = []
	if topdown:
		rows.append((top, dirnames, filenames))
	for name in dirnames:
		rows.extend(walk(join(top, name), topdown))
	if not topdown:
		rows.append((top, dirnames, filenames))
	return rows


def abspath(pathname):
	real = php.realpath(pathname)
	if real:
		return _norm(real)
	cwd = getcwd()
	if _norm(pathname).startswith('/'):
		return _norm(pathname)
	return join(cwd, pathname)


def realpath(pathname):
	return php.realpath(pathname)


def getcwd():
	return _norm(php.call('getcwd'))


def normpath(pathname):
	parts = []
	for part in _norm(pathname).split('/'):
		if part == '' or part == '.':
			continue
		if part == '..':
			if len(parts) > 0:
				parts.pop()
			continue
		parts.append(part)
	prefix = '/' if _norm(pathname).startswith('/') else ''
	return prefix + '/'.join(parts)


def relpath(pathname, start=None):
	if start is None:
		start = getcwd()
	base = _norm(start).rstrip('/') + '/'
	pathname = _norm(pathname)
	if pathname.startswith(base):
		return pathname.replace(base, '', 1)
	return pathname


path = object()
path.join = join
path.dirname = dirname
path.basename = basename
path.splitext = splitext
path.exists = exists
path.isfile = isfile
path.isdir = isdir
path.abspath = abspath
path.realpath = realpath
path.normpath = normpath
path.relpath = relpath
