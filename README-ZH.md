# phpy

`phpy` 是一个用纯 PHP 编写、兼容 Python 3.12 语法的解释器。它可以让 PHP 运行 Python 文件、执行 Python 源码字符串、导入 Python 模块，并且可以在 Python 代码里通过内置的 `php` 桥接模块调用 PHP 函数。

- en_US [English](README.md)
- zh_CN [简体中文](README-ZH.md)

## 兼容性

- PHP 5.2
- PHP 7.4
- PHP 8.2
- Python 3.12 语法

这些 demo 不需要安装 Python 运行时，因为 `phpy` 会在 PHP 内解释执行 Python 代码。

`phpy` 是纯 PHP 实现：不需要 `.so` 扩展文件，不需要安装 PHP 扩展，也不需要重启 PHP 服务。

## 示例文件

- `test.php` - 主 PHP demo，展示常用的 `phpy` API。
- `app/test.py` - 最简单的 Python 文件，用于演示 `run()`。
- `app/phpinfo_demo.py` - Python 模块，调用 PHP 的 `phpinfo()` 并返回输出内容。

## 运行示例

运行完整 PHP demo：

```bash
php test.php
```

输出开头类似：

```text
1. app/test.py output:
hello from app/test.py

2. Calculator.add(12, 30) = 42
3. app/phpinfo_demo.py returned phpinfo length = ...
```

也可以通过 `phpy` 的 CLI 入口直接运行 Python 文件：

```bash
php phpy/phpy.php app/test.py
```

期望输出：

```text
hello from app/test.py
```

## PHPY 用法

先加载 `phpy`，并创建解释器实例：

```php
require dirname(__FILE__) . '/phpy/phpy.php';

$phpy = new PHPY();
```

### 1. 运行 Python 文件

如果已经有 Python 文件路径，使用 `run()`：

```php
$phpy->run(dirname(__FILE__) . '/app/test.py');
```

它会执行 `app/test.py`：

```python
print('hello from app/test.py')
```

### 2. 执行 Python 源码并调用 Python 类

使用 `exec()` 可以执行 PHP 字符串里的 Python 源码。返回值是模块代理对象，可以在 PHP 中访问 Python 里的变量、类和函数：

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

`$result` 的结果是：

```text
42
```

### 3. 从自定义目录导入 Python 模块

使用 `addPath()` 把目录加入模块搜索路径，然后用 `import()` 按模块名导入：

```php
$phpy->addPath(dirname(__FILE__) . '/app');

$appDemo = $phpy->import('phpinfo_demo');
$phpinfo = $appDemo->get_phpinfo();
```

这里导入的是 `app/phpinfo_demo.py`：

```python
import php


def get_phpinfo():
    php.call('ob_start')
    php.phpinfo()
    return php.call('ob_get_clean')
```

## 在 Python 中调用 PHP

Python 代码可以导入内置的 `php` 模块：

```python
import php
```

然后可以用下面两种方式调用 PHP 函数：

```python
php.call('strlen', 'hello')
php.phpinfo()
```

`php.call('ob_start')` 表示调用 PHP 的 `ob_start()` 函数。在 `phpinfo_demo.py` 示例里使用输出缓冲，是因为 `phpinfo()` 默认直接输出内容，不会把内容作为字符串返回：

```python
php.call('ob_start')
php.phpinfo()
return php.call('ob_get_clean')
```

它等价于 PHP 中的写法：

```php
ob_start();
phpinfo();
$html = ob_get_clean();
```

## API 总结

- `$phpy->run($file)` - 按文件路径运行 Python 文件。
- `$phpy->exec($source)` - 执行字符串形式的 Python 源码，并返回模块代理对象。
- `$phpy->addPath($dir)` - 把目录加入 Python 模块搜索路径。
- `$phpy->import($moduleName)` - 按模块名导入 Python 模块，并返回模块代理对象。
- `php.call($name, *args)` - 在 Python 中调用 PHP 函数。
