# phpy

`phpy` is a Python 3.12 syntax compatible interpreter written in pure PHP. It lets PHP code run Python files, execute Python source strings, import Python modules, and call PHP functions from Python through the bundled `php` bridge module.

- en_US [English](README.md)
- zh_CN [简体中文](README-ZH.md)

## Compatibility

- PHP 5.2
- PHP 7.4
- PHP 8.2
- Python 3.12 syntax

No Python runtime is required for these demos, because `phpy` interprets Python code in PHP.

`phpy` is pure PHP: it does not require any `.so` extension file, PHP extension installation, or PHP service restart.

## Demo Files

- `test.php` - main PHP demo that shows the common `phpy` APIs.
- `app/test.py` - minimal Python file used by the `run()` demo.
- `app/phpinfo_demo.py` - Python module that calls PHP `phpinfo()` and returns its output.

## Run the Demos

Run the full PHP demo:

```bash
php test.php
```

Expected output starts with:

```text
1. app/test.py output:
hello from app/test.py

2. Calculator.add(12, 30) = 42
3. app/phpinfo_demo.py returned phpinfo length = ...
```

You can also run a Python file directly through the `phpy` CLI entry:

```bash
php phpy/phpy.php app/test.py
```

Expected output:

```text
hello from app/test.py
```

## PHPY Usage

Load `phpy` and create an interpreter:

```php
require dirname(__FILE__) . '/phpy/phpy.php';

$phpy = new PHPY();
```

### 1. Run a Python File

Use `run()` when you already have a Python file path:

```php
$phpy->run(dirname(__FILE__) . '/app/test.py');
```

This executes `app/test.py`:

```python
print('hello from app/test.py')
```

### 2. Execute Python Source and Call a Python Class

Use `exec()` to execute Python source code from a PHP string. The returned module proxy exposes Python variables, classes, and functions to PHP:

```php
$source = <<<PY
class Calculator:
    def add(self, a, b):
        return a + b
PY;

$main = $phpy->exec($source);

$calculator = $main->Calculator();
$result = $calculator->add(12, 30);
```

`$result` is:

```text
42
```

### 3. Import a Python Module from a Custom Directory

Use `addPath()` to add a directory to the module search path, then use `import()` with the module name:

```php
$phpy->addPath(dirname(__FILE__) . '/app');

$appDemo = $phpy->import('phpinfo_demo');
$phpinfo = $appDemo->get_phpinfo();
```

This imports `app/phpinfo_demo.py`:

```python
import php


def get_phpinfo():
    php.call('ob_start')
    php.phpinfo()
    return php.call('ob_get_clean')
```

## Calling PHP from Python

Python code can import the bundled `php` module:

```python
import php
```

Then call PHP functions in either of these forms:

```python
php.call('strlen', 'hello')
php.phpinfo()
```

`php.call('ob_start')` calls PHP's `ob_start()` function. In the `phpinfo_demo.py` example, output buffering is used because `phpinfo()` prints output directly instead of returning it as a string:

```python
php.call('ob_start')
php.phpinfo()
return php.call('ob_get_clean')
```

This is equivalent to the PHP pattern:

```php
ob_start();
phpinfo();
$html = ob_get_clean();
```

## API Summary

- `$phpy->run($file)` - run a Python file by path.
- `$phpy->exec($source)` - execute Python source code from a string and return a module proxy.
- `$phpy->addPath($dir)` - add a directory to the Python module search path.
- `$phpy->import($moduleName)` - import a Python module by name and return a module proxy.
- `php.call($name, *args)` - call a PHP function from Python.
