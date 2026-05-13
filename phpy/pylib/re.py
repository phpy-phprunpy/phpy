import php


class RegexResult:
	def __init__(self, pattern, string, text, start=0):
		self.re = pattern
		self.string = string
		self._text = text
		self._start = start

	def group(self, index=0):
		if index != 0:
			raise IndexError
		return self._text

	def groups(self):
		return ()

	def start(self, index=0):
		if index != 0:
			raise IndexError
		return self._start

	def end(self, index=0):
		if index != 0:
			raise IndexError
		return self._start + len(self._text)

	def span(self, index=0):
		return (self.start(index), self.end(index))


class Pattern:
	def __init__(self, pattern, flags=0):
		self.pattern = pattern
		self.flags = flags

	def search(self, string):
		return search(self.pattern, string, self.flags)

	def match(self, string):
		return match(self.pattern, string, self.flags)

	def fullmatch(self, string):
		return fullmatch(self.pattern, string, self.flags)

	def split(self, string, maxsplit=0):
		return split(self.pattern, string, maxsplit, self.flags)

	def findall(self, string):
		return findall(self.pattern, string, self.flags)

	def sub(self, repl, string, count=0):
		return sub(self.pattern, repl, string, count, self.flags)

	def subn(self, repl, string, count=0):
		return subn(self.pattern, repl, string, count, self.flags)


def escape(string):
	return php.preg_quote(string)


def _wrap(pattern):
	return '/' + pattern.replace('/', '\\/') + '/'


def _find_text(pattern, string, start_anchor=False, end_anchor=False):
	if end_anchor:
		pattern = '\\A(?:' + pattern + ')\\z'
	elif start_anchor:
		pattern = '\\A(?:' + pattern + ')'
	result = php.call('preg_match', _wrap(pattern), string)
	if result:
		if end_anchor:
			text = string
			start = 0
		else:
			text, start = _first_text(pattern, string)
		return RegexResult(pattern, string, text, start)
	return None


def _first_text(pattern, string):
	parts = php.preg_split(_wrap('(' + pattern + ')'), string, 2, 2)
	if len(parts) >= 2:
		return parts[1], len(parts[0])
	return '', -1


def search(pattern, string, flags=0):
	return _find_text(pattern, string, False, False)


def match(pattern, string, flags=0):
	return _find_text(pattern, string, True, False)


def fullmatch(pattern, string, flags=0):
	return _find_text(pattern, string, False, True)


def split(pattern, string, maxsplit=0, flags=0):
	limit = -1 if maxsplit == 0 else maxsplit + 1
	return php.preg_split(_wrap(pattern), string, limit, flags)


def findall(pattern, string, flags=0):
	parts = php.preg_split(_wrap('(' + pattern + ')'), string, -1, 2)
	out = []
	for i in range(1, len(parts), 2):
		out.append(parts[i])
	return out


def sub(pattern, repl, string, count=0, flags=0):
	return php.preg_replace(_wrap(pattern), repl, string, -1 if count == 0 else count)


def subn(pattern, repl, string, count=0, flags=0):
	out = sub(pattern, repl, string, count, flags)
	parts = php.preg_split(_wrap('(' + pattern + ')'), string, -1, 2)
	return (out, int((len(parts) - 1) / 2))


def compile(pattern, flags=0):
	return Pattern(pattern, flags)
