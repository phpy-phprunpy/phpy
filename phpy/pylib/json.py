def loads(s):
	return __phpy_json_loads(s)


def dumps(obj, indent=None):
	if indent is None:
		return __phpy_json_dumps(obj)
	return __phpy_json_dumps(obj, indent)


def load(fp):
	return loads(fp.read())


def dump(obj, fp, indent=None):
	fp.write(dumps(obj, indent))
	return None
