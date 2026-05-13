<?php
/**
 * PHPY.php
 *
 * A small Python-like interpreter written in pure PHP.
 *
 * Usage as a library:
 *   require __DIR__ . '/phpy/phpy.php';
 *   $phpy = new PHPY();
 *   $main = $phpy->exec("x = 1\nprint(x + 2)\n");
 *
 * Usage as CLI:
 *   php phpy.php script.py
 *
 * This is a clean PHP rewrite, not a binding to pocketpy/CPython.
 */

class PHPY_Error extends Exception {}

class PHPY_Runtime
{
    public static function baseDir()
    {
        return dirname(__FILE__);
    }

    public static function isNativeCallable($value)
    {
        return $value instanceof PHPY_NativeCallable || is_callable($value);
    }

    public static function callNative($callable, $args)
    {
        if ($callable instanceof PHPY_NativeCallable) {
            return $callable->call($args);
        }
        return call_user_func($callable, $args);
    }

    public static function objectId($object)
    {
        if (function_exists('spl_object_id')) {
            return spl_object_id($object);
        }
        return abs(crc32(spl_object_hash($object)));
    }

    public static function intDiv($a, $b)
    {
        if (function_exists('intdiv')) {
            return intdiv($a, $b);
        }
        return (int)floor($a / $b);
    }

    public static function streamGetContents($handle)
    {
        if (function_exists('stream_get_contents')) {
            return stream_get_contents($handle);
        }
        $data = '';
        while (!feof($handle)) {
            $data .= fread($handle, 8192);
        }
        return $data;
    }

    public static function jsonEncode($value, $pretty)
    {
        $flags = 0;
        if (defined('JSON_PRESERVE_ZERO_FRACTION')) {
            $flags |= JSON_PRESERVE_ZERO_FRACTION;
        }
        if ($pretty && defined('JSON_PRETTY_PRINT')) {
            $flags |= JSON_PRETTY_PRINT;
        }
        if ($flags !== 0) {
            return json_encode($value, $flags);
        }
        return json_encode($value);
    }
}

class PHPY_NativeCallable
{
    private $object;
    private $method;
    private $context;

    public function __construct($object, $method, $context = null)
    {
        $this->object = $object;
        $this->method = $method;
        $this->context = $context;
    }

    public function call($args)
    {
        return call_user_func(array($this->object, $this->method), $args, $this->context);
    }
}

class PHPY_Sentinel
{
    private static $ellipsis;
    private static $notImplemented;

    public static function ellipsis()
    {
        if (self::$ellipsis === null) {
            self::$ellipsis = new self();
        }
        return self::$ellipsis;
    }

    public static function notImplemented()
    {
        if (self::$notImplemented === null) {
            self::$notImplemented = new self();
        }
        return self::$notImplemented;
    }
}

class PHPY_UnboundLocal
{
    public $name;

    public function __construct($name)
    {
        $this->name = $name;
    }
}

class PHPY_Token
{
    public $type;
    public $value;
    public $line;
    public $col;

    public function __construct($type, $value, $line, $col)
    {
        $this->type = $type;
        $this->value = $value;
        $this->line = $line;
        $this->col = $col;
    }
}

class PHPY_List implements IteratorAggregate, Countable
{
    public $items = array();

    public function __construct($items = array())
    {
        $this->items = array_values($items);
    }

    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new ArrayIterator($this->items);
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return count($this->items);
    }
}

class PHPY_Tuple extends PHPY_List {}

class PHPY_Bytes implements Countable
{
    public $data;

    public function __construct($data = '')
    {
        $this->data = (string)$data;
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return strlen($this->data);
    }
}

class PHPY_ByteArray extends PHPY_Bytes {}

class PHPY_MemoryView implements Countable
{
    public $data;

    public function __construct($value = '')
    {
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_ByteArray) {
            $this->data = $value->data;
        } else {
            $this->data = (string)$value;
        }
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return strlen($this->data);
    }
}

class PHPY_Complex
{
    public $real;
    public $imag;

    public function __construct($real = 0.0, $imag = 0.0)
    {
        $this->real = (float)$real;
        $this->imag = (float)$imag;
    }
}

class PHPY_File
{
    public $handle;
    public $binary;

    public function __construct($path, $mode)
    {
        $this->binary = strpos($mode, 'b') !== false;
        $phpMode = str_replace(array('t', 'b'), '', $mode);
        if ($phpMode === 'r') $phpMode = 'rb';
        elseif ($phpMode === 'w') $phpMode = 'wb';
        elseif ($phpMode === 'a') $phpMode = 'ab';
        elseif ($phpMode === 'rt') $phpMode = 'rb';
        elseif ($phpMode === 'wt') $phpMode = 'wb';
        $this->handle = fopen($path, $phpMode);
        if (!$this->handle) {
            throw new PHPY_Error('FileNotFoundError: ' . $path);
        }
    }
}

class PHPY_Slice
{
    public $start;
    public $stop;
    public $step;

    public function __construct($start = null, $stop = null, $step = null)
    {
        $this->start = $start;
        $this->stop = $stop;
        $this->step = $step;
    }
}

class PHPY_Set implements IteratorAggregate, Countable
{
    public $items = array();

    public function __construct($items = array())
    {
        $this->items = $items;
    }

    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new ArrayIterator(array_values($this->items));
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return count($this->items);
    }
}

class PHPY_FrozenSet extends PHPY_Set {}

class PHPY_Dict implements IteratorAggregate, Countable
{
    public $items = array();
    public $envRef = null;

    public function __construct($items = array(), $envRef = null)
    {
        $this->items = $items;
        $this->envRef = $envRef;
    }

    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new ArrayIterator($this->items);
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return count($this->items);
    }
}

class PHPY_Object
{
    public $attrs = array();
    public $classEnv = null;
    public $classRef = null;
}

class PHPY_Class
{
    public $name;
    public $env;
    public $base;
    public $module;

    public function __construct($name, $env = null, $base = null, $module = '__main__')
    {
        $this->name = $name;
        $this->env = $env;
        $this->base = $base;
        $this->module = $module;
    }

    public function call($args)
    {
        $obj = null;
        $hadNew = false;
        try {
            $new = $this->lookup('__new__');
            if ($new instanceof PHPY_Function) {
                $hadNew = true;
                $created = $new->call(array_merge(array($this), $args));
                if ($created instanceof PHPY_Object) {
                    $obj = $created;
                }
            }
        } catch (PHPY_Error $e) {
        }
        if ($obj === null) {
            $obj = new PHPY_Object();
            $obj->classEnv = $this->env;
            $obj->classRef = $this;
        }
        $init = null;
        try {
            $init = $this->lookup('__init__');
        } catch (PHPY_Error $e) {
        }
        if ($init instanceof PHPY_Function) {
            $init->call(array_merge(array($obj), $args));
        } elseif (!$hadNew && count($args) > 0) {
            throw new PHPY_Error('TypeError: ' . $this->name . '() takes no arguments');
        }
        return $obj;
    }

    public function lookup($name)
    {
        if ($this->env !== null && $this->env->hasLocal($name)) {
            return $this->env->get($name);
        }
        if ($this->base instanceof PHPY_Class) {
            return $this->base->lookup($name);
        }
        throw new PHPY_Error("AttributeError: class has no attribute '" . $name . "'");
    }

    public function isSubclassOf($type)
    {
        if ($this === $type) {
            return true;
        }
        return $this->base instanceof PHPY_Class && $this->base->isSubclassOf($type);
    }

    public function isSubclassOfName($name)
    {
        if ($this->name === $name) {
            return true;
        }
        return $this->base instanceof PHPY_Class && $this->base->isSubclassOfName($name);
    }

}

class PHPY_EnumMember
{
    public $owner;
    public $name;
    public $value;

    public function __construct($owner, $name, $value)
    {
        $this->owner = $owner;
        $this->name = $name;
        $this->value = $value;
    }
}

class PHPY_BoundMethod
{
    private $self;
    private $fn;

    public function __construct($self, $fn)
    {
        $this->self = $self;
        $this->fn = $fn;
    }

    public function call($args)
    {
        return $this->fn->call(array_merge(array($this->self), $args));
    }

    public function sameBinding($other)
    {
        return $other instanceof PHPY_BoundMethod && $this->self === $other->self && $this->fn === $other->fn;
    }

    public function isGeneratorFunction()
    {
        return $this->fn->isGeneratorFunction();
    }
}

class PHPY_Property
{
    public $fget;
    public $fset;

    public function __construct($fget = null, $fset = null)
    {
        $this->fget = $fget;
        $this->fset = $fset;
    }
}

class PHPY_StaticMethod
{
    public $fn;

    public function __construct($fn)
    {
        $this->fn = $fn;
    }
}

class PHPY_ClassMethod
{
    public $fn;

    public function __construct($fn)
    {
        $this->fn = $fn;
    }
}

class PHPY_Iterator
{
    private $items;
    private $index = 0;
    private $object;
    private $nextMethod;
    private $stopValue;
    private $hasStopValue;

    public function __construct($items = null, $object = null, $nextMethod = null, $stopValue = null, $hasStopValue = false)
    {
        $this->items = $items;
        $this->object = $object;
        $this->nextMethod = $nextMethod;
        $this->stopValue = $stopValue;
        $this->hasStopValue = $hasStopValue;
    }

    public function next()
    {
        if ($this->items !== null) {
            if ($this->items instanceof PHPY_List) {
                if ($this->index >= count($this->items->items)) {
                    $this->throwStopIteration();
                }
                $item = $this->items->items[$this->index++];
                if ($item instanceof PHPY_GeneratorException) {
                    throw $item->exception;
                }
                return $item;
            } else {
                if ($this->index >= count($this->items)) {
                    $this->throwStopIteration();
                }
                $item = $this->items[$this->index++];
                if ($item instanceof PHPY_GeneratorException) {
                    throw $item->exception;
                }
                return $item;
            }
        }
        if ($this->nextMethod !== null) {
            if (is_callable($this->nextMethod)) {
                return call_user_func($this->nextMethod);
            }
            return $this->nextMethod->call(array());
        }
        throw new PHPY_Error('StopIteration');
    }

    private function throwStopIteration()
    {
        if ($this->hasStopValue) {
            throw new PHPY_Error('StopIteration: ' . $this->stopValue);
        }
        throw new PHPY_Error('StopIteration');
    }
}

class PHPY_GeneratorException
{
    public $exception;

    public function __construct($exception)
    {
        $this->exception = $exception;
    }
}

class PHPY_PhpSymbol
{
    public $name;

    public function __construct($name)
    {
        $this->name = $name;
    }
}

class PHPY_PhpMember
{
    public $object;
    public $name;

    public function __construct($object, $name)
    {
        $this->object = $object;
        $this->name = $name;
    }
}

class PHPY_ValueFormatter
{
    private $oldStyleValues = array();
    private $oldStyleIndex = 0;

    public function format($value)
    {
        if ($value === null) {
            return 'None';
        }
        if ($value === true) {
            return 'True';
        }
        if ($value === false) {
            return 'False';
        }
        if ($value instanceof PHPY_Sentinel) {
            return $value === PHPY_Sentinel::ellipsis() ? 'Ellipsis' : 'NotImplemented';
        }
        if (is_float($value)) {
            return $this->floatRepr($value);
        }
        if (is_string($value)) {
            return $value;
        }
        if ($value instanceof PHPY_Tuple) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            if (count($out) === 1) {
                return '(' . $out[0] . ',)';
            }
            return '(' . implode(', ', $out) . ')';
        }
        if ($value instanceof PHPY_List) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            return '[' . implode(', ', $out) . ']';
        }
        if ($value instanceof PHPY_Set) {
            if (count($value->items) === 0) {
                return $value instanceof PHPY_FrozenSet ? 'frozenset()' : 'set()';
            }
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            $body = '{' . implode(', ', $out) . '}';
            return $value instanceof PHPY_FrozenSet ? 'frozenset(' . $body . ')' : $body;
        }
        if ($value instanceof PHPY_Dict) {
            $out = array();
            foreach ($value->items as $k => $v) {
                $out[] = $this->repr($k) . ': ' . $this->repr($v);
            }
            return '{' . implode(', ', $out) . '}';
        }
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_ByteArray) {
            return $this->repr($value);
        }
        if ($value instanceof PHPY_MemoryView) {
            return '<memory at ' . PHPY_Runtime::objectId($value) . '>';
        }
        if ($value instanceof PHPY_ExceptionValue) {
            return $this->exceptionMessage($value);
        }
        if ($value instanceof PHPY_Class) {
            return "<class '" . $value->name . "'>";
        }
        if ($value instanceof PHPY_Object) {
            if ($value->classRef instanceof PHPY_Class) {
                try {
                    $method = $value->classRef->lookup('__str__');
                    if ($method instanceof PHPY_Function) {
                        $bound = new PHPY_BoundMethod($value, $method);
                        return (string)$bound->call(array());
                    }
                } catch (PHPY_Error $e) {
                }
                try {
                    $method = $value->classRef->lookup('__repr__');
                    if ($method instanceof PHPY_Function) {
                        $bound = new PHPY_BoundMethod($value, $method);
                        return (string)$bound->call(array());
                    }
                } catch (PHPY_Error $e) {
                }
                return '<' . $value->classRef->name . ' object at ' . PHPY_Runtime::objectId($value) . '>';
            }
            return '<object at ' . PHPY_Runtime::objectId($value) . '>';
        }
        if ($value instanceof PHPY_EnumMember) {
            return $value->owner . '.' . $value->name;
        }
        if ($value instanceof PHPY_PhpSymbol) {
            return '<php-symbol ' . $value->name . '>';
        }
        return (string)$value;
    }

    public function repr($value)
    {
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_ByteArray) {
            $escaped = '';
            for ($i = 0; $i < strlen($value->data); $i++) {
                $ch = $value->data[$i];
                $ord = ord($ch);
                if ($ch === "\\") $escaped .= "\\\\";
                elseif ($ch === "\n") $escaped .= "\\n";
                elseif ($ch === "\t") $escaped .= "\\t";
                elseif ($ch === "\r") $escaped .= "\\r";
                elseif ($ch === "'") $escaped .= "\\'";
                elseif ($ord < 32 || $ord >= 127) $escaped .= sprintf("\\x%02x", $ord);
                else $escaped .= $ch;
            }
            return $value instanceof PHPY_ByteArray ? "bytearray(b'" . $escaped . "')" : "b'" . $escaped . "'";
        }
        if ($value instanceof PHPY_MemoryView) {
            return '<memory at ' . PHPY_Runtime::objectId($value) . '>';
        }
        if (is_string($value)) {
            $escaped = '';
            $bytes = strlen($value);
            for ($i = 0; $i < $bytes; $i++) {
                $ch = $value[$i];
                $ord = ord($ch);
                if ($ch === "\\") $escaped .= "\\\\";
                elseif ($ch === "\n") $escaped .= "\\n";
                elseif ($ch === "\t") $escaped .= "\\t";
                elseif ($ch === "\r") $escaped .= "\\r";
                elseif ($ch === "\x08") $escaped .= "\\b";
                elseif ($ch === "'") $escaped .= "\\'";
                elseif ($ord < 32 || $ord === 127) $escaped .= sprintf("\\x%02x", $ord);
                else $escaped .= $ch;
            }
            return "'" . $escaped . "'";
        }
        if ($value instanceof PHPY_Tuple) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            if (count($out) === 1) {
                return '(' . $out[0] . ',)';
            }
            return '(' . implode(', ', $out) . ')';
        }
        if ($value instanceof PHPY_List) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            return '[' . implode(', ', $out) . ']';
        }
        if ($value instanceof PHPY_Set) {
            if (count($value->items) === 0) {
                return $value instanceof PHPY_FrozenSet ? 'frozenset()' : 'set()';
            }
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->repr($item);
            }
            $body = '{' . implode(', ', $out) . '}';
            return $value instanceof PHPY_FrozenSet ? 'frozenset(' . $body . ')' : $body;
        }
        if ($value instanceof PHPY_Dict) {
            $out = array();
            foreach ($value->items as $k => $v) {
                $out[] = $this->repr($k) . ': ' . $this->repr($v);
            }
            return '{' . implode(', ', $out) . '}';
        }
        if ($value instanceof PHPY_Slice) {
            return 'slice(' . $this->repr($value->start) . ', ' . $this->repr($value->stop) . ', ' . $this->repr($value->step) . ')';
        }
        if ($value instanceof PHPY_ExceptionValue) {
            $out = array();
            foreach ($value->args as $arg) {
                $out[] = $this->repr($arg);
            }
            return $value->name . '(' . implode(', ', $out) . ')';
        }
        if ($value instanceof PHPY_Function) {
            return '<function ' . $value->getName() . ' at ' . PHPY_Runtime::objectId($value) . '>';
        }
        if ($value instanceof PHPY_Object) {
            $className = $value->classRef instanceof PHPY_Class ? $value->classRef->name : 'object';
            if ($value->classRef instanceof PHPY_Class) {
                try {
                    $method = $value->classRef->lookup('__repr__');
                    if ($method instanceof PHPY_Function) {
                        $bound = new PHPY_BoundMethod($value, $method);
                        return (string)$bound->call(array());
                    }
                } catch (PHPY_Error $e) {
                }
            }
            return '<' . $className . ' object at ' . PHPY_Runtime::objectId($value) . '>';
        }
        if ($value instanceof PHPY_EnumMember) {
            return '<' . $value->owner . '.' . $value->name . ': ' . $this->repr($value->value) . '>';
        }
        if ($value instanceof PHPY_NativeCallable || is_callable($value)) {
            return '<nativefunc object>';
        }
        return $this->format($value);
    }

    public function oldStyleFormat($format, $value)
    {
        $this->oldStyleValues = ($value instanceof PHPY_Tuple) ? $value->items : array($value);
        $this->oldStyleIndex = 0;
        return preg_replace_callback('/%(%|[sdirf])/', array($this, 'oldStyleFormatMatch'), $format);
    }

    public function oldStyleFormatMatch($m)
    {
        if ($m[1] === '%') {
            return '%';
        }
        $v = array_key_exists($this->oldStyleIndex, $this->oldStyleValues) ? $this->oldStyleValues[$this->oldStyleIndex++] : null;
        if ($m[1] === 'r') {
            return $this->repr($v);
        }
        if ($m[1] === 'd' || $m[1] === 'i') {
            return (string)intval($v);
        }
        if ($m[1] === 'f') {
            return number_format((float)$v, 6, '.', '');
        }
        return $this->format($v);
    }

    public function applyMiniFormat($value, $format, $textValue = null)
    {
        $align = '';
        $fill = ' ';
        if (strlen($format) >= 2 && strpos('<>^', $format[1]) !== false) {
            $fill = $format[0];
            $align = $format[1];
            $format = substr($format, 2);
        } elseif ($format !== '' && strpos('<>^', $format[0]) !== false) {
            $align = $format[0];
            $format = substr($format, 1);
        }
        $zero = false;
        if ($format !== '' && $format[0] === '0') {
            $zero = true;
            $fill = '0';
            $format = substr($format, 1);
        }
        $type = '';
        if ($format !== '' && preg_match('/[a-zA-Z]$/', $format)) {
            $type = substr($format, -1);
            $format = substr($format, 0, -1);
        }
        $precision = null;
        if (strpos($format, '.') !== false) {
            list($widthText, $precisionText) = explode('.', $format, 2);
            $precision = intval($precisionText);
        } else {
            $widthText = $format;
        }
        $width = $widthText === '' ? 0 : intval($widthText);
        if ($type === 'f' || ($precision !== null && (is_int($value) || is_float($value)))) {
            $s = number_format((float)$value, $precision === null ? 6 : $precision, '.', '');
        } elseif ($type === 'd') {
            $s = (string)intval($value);
        } else {
            $s = $textValue === null ? $this->format($value) : $textValue;
        }
        if ($align === '' && !(is_int($value) || is_float($value)) && $type !== 'd' && $type !== 'f') {
            $align = '<';
        }
        if ($width > strlen($s)) {
            $n = $width - strlen($s);
            if ($align === '<') {
                $s = $s . str_repeat($fill, $n);
            } elseif ($align === '^') {
                $left = PHPY_Runtime::intDiv($n, 2);
                $right = $n - $left;
                $s = str_repeat($fill, $left) . $s . str_repeat($fill, $right);
            } else {
                $s = str_repeat($fill, $n) . $s;
            }
        }
        return $s;
    }

    private function floatRepr($value)
    {
        if (is_nan($value)) {
            return 'nan';
        }
        if (is_infinite($value)) {
            return $value < 0 ? '-inf' : 'inf';
        }
        if ($value == 0.0 && strpos((string)json_encode($value), '-') === 0) {
            return '-0.0';
        }
        if (floor($value) == $value) {
            return number_format($value, 1, '.', '');
        }
        return (string)$value;
    }

    private function exceptionMessage($value)
    {
        if (!($value instanceof PHPY_ExceptionValue)) {
            return '';
        }
        if (count($value->args) === 0) {
            return '';
        }
        if (count($value->args) === 1) {
            if ($value->name === 'KeyError' && is_string($value->args[0])) {
                return $this->repr($value->args[0]);
            }
            return $this->format($value->args[0]);
        }
        return $this->format(new PHPY_Tuple($value->args));
    }
}

class PHPY_ExceptionRuntime
{
    private $formatter;

    public function __construct()
    {
        $this->formatter = new PHPY_ValueFormatter();
    }

    public function isExceptionName($e, $name)
    {
        if (!($e instanceof PHPY_Error)) {
            return false;
        }
        return $this->exceptionNameFromMessage((string)$e->getMessage()) === $name;
    }

    public function isExceptionTypeName($name)
    {
        return is_string($name) && ($name === 'Exception' || $name === 'BaseException' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(Error|Exception|Exit|Iteration)$/', $name));
    }

    public function exceptionNameFromMessage($message)
    {
        if (preg_match('/^(Exception|BaseException|[A-Za-z_][A-Za-z0-9_]*(?:Error|Exception|Exit|Iteration))\b/', $message, $m)) {
            return $m[1];
        }
        $pos = strpos($message, ':');
        if ($pos !== false) {
            return substr($message, 0, $pos);
        }
        return $message;
    }

    public function exceptionArgsFromMessage($message)
    {
        $pos = strpos($message, ':');
        if ($pos === false) {
            return array();
        }
        $text = trim(substr($message, $pos + 1));
        if ($text === '') {
            return array();
        }
        if (strlen($text) >= 2 && $text[0] === "'" && substr($text, -1) === "'") {
            return array(substr($text, 1, -1));
        }
        if (preg_match('/^-?\d+$/', $text)) {
            return array((int)$text);
        }
        return array($text);
    }

    public function exceptionValueFromThrowable($e)
    {
        if ($e instanceof PHPY_Error) {
            $msg = (string)$e->getMessage();
            return new PHPY_ExceptionValue($this->exceptionNameFromMessage($msg), $this->exceptionArgsFromMessage($msg));
        }
        return new PHPY_ExceptionValue(get_class($e), array($e->getMessage()));
    }

    public function exceptionMessage($value)
    {
        if (!($value instanceof PHPY_ExceptionValue)) {
            return '';
        }
        if (count($value->args) === 0) {
            return '';
        }
        if (count($value->args) === 1) {
            if ($value->name === 'KeyError' && is_string($value->args[0])) {
                return $this->formatter->repr($value->args[0]);
            }
            return $this->formatter->format($value->args[0]);
        }
        return $this->formatter->format(new PHPY_Tuple($value->args));
    }
}

class PHPY_Interop
{
    public function phpArgs($args)
    {
        $out = array();
        foreach ($args as $arg) {
            if (is_array($arg) && isset($arg['__phpy_kwarg__'])) {
                $out[$arg['name']] = $this->toPhpValue($arg['value']);
            } else {
                $out[] = $this->toPhpValue($arg);
            }
        }
        return $out;
    }

    public function toPhpValue($value)
    {
        if ($value instanceof PHPY_Proxy) {
            return $this->toPhpValue($value->__phpyValue());
        }
        if ($value instanceof PHPY_Tuple || $value instanceof PHPY_List) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->toPhpValue($item);
            }
            return $out;
        }
        if ($value instanceof PHPY_Dict) {
            $out = array();
            foreach ($value->items as $k => $v) {
                $out[$k] = $this->toPhpValue($v);
            }
            return $out;
        }
        if ($value instanceof PHPY_Sentinel) {
            return null;
        }
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_ByteArray || $value instanceof PHPY_MemoryView) {
            return $value->data;
        }
        return $value;
    }

    public function toJsonValue($value)
    {
        if ($value instanceof PHPY_Tuple || $value instanceof PHPY_List) {
            $out = array();
            foreach ($value->items as $item) {
                $out[] = $this->toJsonValue($item);
            }
            return $out;
        }
        if ($value instanceof PHPY_Dict) {
            $object = new stdClass();
            foreach ($value->items as $k => $v) {
                $object->{(string)$k} = $this->toJsonValue($v);
            }
            return $object;
        }
        if ($value instanceof PHPY_Class || $value instanceof PHPY_PhpSymbol || $value instanceof PHPY_NativeCallable || $value instanceof PHPY_Function || $value instanceof PHPY_BoundMethod) {
            throw new PHPY_Error('TypeError: object is not JSON serializable');
        }
        if ($value instanceof PHPY_Sentinel) {
            return null;
        }
        return $value;
    }

    public function fromPhpValue($value)
    {
        if ($value instanceof PHPY_Proxy) {
            return $value->__phpyValue();
        }
        if (is_array($value)) {
            if (count($value) === 0) {
                return new PHPY_List(array());
            }
            $isList = array_keys($value) === range(0, count($value) - 1);
            if ($isList) {
                $items = array();
                foreach ($value as $item) {
                    $items[] = $this->fromPhpValue($item);
                }
                return new PHPY_List($items);
            }
            $items = array();
            foreach ($value as $k => $v) {
                $items[(string)$k] = $this->fromPhpValue($v);
            }
            return new PHPY_Dict($items);
        }
        return $value;
    }

    public function callPhpSymbol($name, $args)
    {
        $phpArgs = $this->phpArgs($args);
        if ($name === '__phpy_web_superglobal') {
            return $this->fromPhpValue($this->webSuperglobal(isset($phpArgs[0]) ? (string)$phpArgs[0] : '', array_slice($phpArgs, 1)));
        }
        if ($name === '__phpy_web_input') {
            return $this->fromPhpValue(file_get_contents('php://input'));
        }
        if ($name === '__phpy_web_header') {
            return $this->fromPhpValue($this->webHeader($phpArgs));
        }
        if ($name === '__phpy_web_headers_sent') {
            return $this->fromPhpValue(headers_sent());
        }
        if ($name === '__phpy_web_headers_list') {
            $headers = headers_list();
            if ($headers === false || $headers === null) {
                $headers = array();
            }
            return $this->fromPhpValue($headers);
        }
        if ($name === '__phpy_web_http_response_code') {
            return $this->fromPhpValue($this->webHttpResponseCode($phpArgs));
        }
        $compat = $this->callCompatPhpSymbol($name, $phpArgs);
        if ($compat[0]) {
            return $this->fromPhpValue($compat[1]);
        }
        if (strpos($name, '::') !== false) {
            $parts = explode('::', $name, 2);
            if (is_callable(array($parts[0], $parts[1]))) {
                return $this->fromPhpValue(call_user_func_array(array($parts[0], $parts[1]), $phpArgs));
            }
        }
        if (function_exists($name)) {
            $result = call_user_func_array($name, $phpArgs);
            if ($name === 'base64_encode' || $name === 'base64_decode') {
                return new PHPY_Bytes($result);
            }
            return $this->fromPhpValue($result);
        }
        if (class_exists($name)) {
            $ref = new ReflectionClass($name);
            return $this->fromPhpValue($ref->newInstanceArgs($phpArgs));
        }
        throw new PHPY_Error('NameError: PHP symbol not found: ' . $name);
    }

    private function callCompatPhpSymbol($name, $args)
    {
        if ($name === 'lcfirst') {
            $text = isset($args[0]) ? (string)$args[0] : '';
            return array(true, $text === '' ? '' : strtolower($text[0]) . substr($text, 1));
        }
        if ($name === 'date_parse_from_format') {
            $format = isset($args[0]) ? (string)$args[0] : '';
            $text = isset($args[1]) ? (string)$args[1] : '';
            $pattern = '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/';
            if ($format === 'Y-m-d H:i:s' && preg_match($pattern, $text, $m)) {
                return array(true, array(
                    'year' => (int)$m[1],
                    'month' => (int)$m[2],
                    'day' => (int)$m[3],
                    'hour' => (int)$m[4],
                    'minute' => (int)$m[5],
                    'second' => (int)$m[6],
                    'error_count' => 0,
                ));
            }
            return array(true, array('error_count' => 1));
        }
        if ($name === 'strstr' || $name === 'stristr') {
            $haystack = isset($args[0]) ? (string)$args[0] : '';
            $needle = isset($args[1]) ? (string)$args[1] : '';
            $beforeNeedle = isset($args[2]) ? (bool)$args[2] : false;
            $pos = $name === 'stristr' ? stripos($haystack, $needle) : strpos($haystack, $needle);
            if ($pos === false) {
                return array(true, false);
            }
            return array(true, $beforeNeedle ? substr($haystack, 0, $pos) : substr($haystack, $pos));
        }
        if ($name === 'array_column') {
            $rows = isset($args[0]) && is_array($args[0]) ? $args[0] : array();
            $columnKey = isset($args[1]) ? $args[1] : null;
            $indexKey = isset($args[2]) ? $args[2] : null;
            $out = array();
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $value = $columnKey === null ? $row : (array_key_exists($columnKey, $row) ? $row[$columnKey] : null);
                if ($indexKey !== null && array_key_exists($indexKey, $row)) {
                    $out[$row[$indexKey]] = $value;
                } else {
                    $out[] = $value;
                }
            }
            return array(true, $out);
        }
        if ($name === 'array_replace') {
            $out = isset($args[0]) && is_array($args[0]) ? $args[0] : array();
            for ($i = 1; $i < count($args); $i++) {
                if (!is_array($args[$i])) {
                    continue;
                }
                foreach ($args[$i] as $k => $v) {
                    $out[$k] = $v;
                }
            }
            return array(true, $out);
        }
        if ($name === 'json_encode') {
            return array(true, json_encode(isset($args[0]) ? $args[0] : null));
        }
        if ($name === 'json_decode') {
            $text = isset($args[0]) ? (string)$args[0] : '';
            $assoc = isset($args[1]) ? (bool)$args[1] : false;
            return array(true, json_decode($text, $assoc));
        }
        if ($name === 'dirname') {
            $path = isset($args[0]) ? (string)$args[0] : '';
            $levels = isset($args[1]) ? (int)$args[1] : 1;
            $out = $path;
            for ($i = 0; $i < max(1, $levels); $i++) {
                $out = dirname($out);
            }
            return array(true, $out);
        }
        if ($name === 'intdiv') {
            $a = isset($args[0]) ? (int)$args[0] : 0;
            $b = isset($args[1]) ? (int)$args[1] : 1;
            return array(true, PHPY_Runtime::intDiv($a, $b));
        }
        if ($name === 'boolval') {
            return array(true, !empty($args[0]));
        }
        if ($name === 'json_last_error_msg') {
            return array(true, 'No error');
        }
        if ($name === 'json_last_error') {
            return array(true, 0);
        }
        if ($name === 'hash_equals') {
            return array(true, isset($args[0], $args[1]) && (string)$args[0] === (string)$args[1]);
        }
        return array(false, null);
    }

    private function webSuperglobal($name, $args)
    {
        $name = strtoupper($name);
        if ($name === 'SERVER') {
            $source = $_SERVER;
        } elseif ($name === 'GET') {
            $source = $_GET;
        } elseif ($name === 'POST') {
            $source = $_POST;
        } elseif ($name === 'COOKIE') {
            $source = $_COOKIE;
        } elseif ($name === 'REQUEST') {
            $source = $_REQUEST;
        } elseif ($name === 'FILES') {
            $source = $_FILES;
        } elseif ($name === 'ENV') {
            $source = $_ENV;
        } else {
            throw new PHPY_Error('ValueError: unknown superglobal ' . $name);
        }
        if (!count($args)) {
            return $source;
        }
        $key = (string)$args[0];
        $default = count($args) > 1 ? $args[1] : null;
        return array_key_exists($key, $source) ? $source[$key] : $default;
    }

    private function webHeader($args)
    {
        $line = isset($args[0]) ? (string)$args[0] : '';
        $replace = isset($args[1]) ? (bool)$args[1] : true;
        $code = isset($args[2]) ? (int)$args[2] : null;
        if ($code === null) {
            header($line, $replace);
        } else {
            header($line, $replace, $code);
        }
        return null;
    }

    private function webHttpResponseCode($args)
    {
        if (!count($args)) {
            if (function_exists('http_response_code')) {
                $code = http_response_code();
                if ($code !== false) {
                    $this->webResponseCode = (int)$code;
                    return (int)$code;
                }
            }
            return $this->webResponseCode;
        }
        $code = (int)$args[0];
        $this->webResponseCode = $code;
        if (function_exists('http_response_code')) {
            http_response_code($code);
        }
        return $code;
    }

    public function toKeyValuePairs($value)
    {
        if ($value instanceof PHPY_Dict) {
            $pairs = array();
            foreach ($value->items as $k => $v) {
                $pairs[] = array($k, $v);
            }
            return $pairs;
        }
        $pairs = array();
        foreach ($this->toPhpArray($value) as $item) {
            $arr = $this->toPhpArray($item);
            if (count($arr) !== 2) {
                throw new PHPY_Error('ValueError: dictionary update sequence element has length ' . count($arr));
            }
            $pairs[] = array($arr[0], $arr[1]);
        }
        return $pairs;
    }

    private function toPhpArray($value)
    {
        if ($value instanceof PHPY_List) {
            return $value->items;
        }
        if ($value instanceof PHPY_Dict) {
            return $value->items;
        }
        if (is_array($value)) {
            return $value;
        }
        return array($value);
    }
}

class PHPY_Module
{
    public $name;
    public $env;
    public $path;

    public function __construct($name, $env, $path = null)
    {
        $this->name = $name;
        $this->env = $env;
        $this->path = $path;
    }
}

class PHPY_Proxy
{
    private $interpreter;
    private $value;

    public function __construct($interpreter, $value)
    {
        $this->interpreter = $interpreter;
        $this->value = $value;
    }

    public function __phpyValue()
    {
        return $this->value;
    }

    public function __get($name)
    {
        return $this->interpreter->proxyWrap($this->interpreter->proxyGet($this->value, $name));
    }

    public function __set($name, $value)
    {
        $this->interpreter->proxySet($this->value, $name, $value);
    }

    public function __call($name, $args)
    {
        $callable = $this->interpreter->proxyGet($this->value, $name);
        return $this->interpreter->proxyCall($callable, $args);
    }

    public function call()
    {
        $args = func_get_args();
        return $this->interpreter->proxyCall($this->value, $args);
    }

    public function __invoke()
    {
        $args = func_get_args();
        return $this->interpreter->proxyCall($this->value, $args);
    }

    public function __toString()
    {
        try {
            return $this->interpreter->proxyString($this->value);
        } catch (Exception $e) {
            return '<phpy object>';
        }
    }
}

class PHPY_ExceptionValue
{
    public $name;
    public $args;

    public function __construct($name, $args = array())
    {
        $this->name = $name instanceof PHPY_Class ? $name->name : (string)$name;
        $this->args = array_values($args);
    }
}

class PHPY_Super
{
    public $class;
    public $self;

    public function __construct($class, $self)
    {
        $this->class = $class;
        $this->self = $self;
    }
}

class PHPY_ReturnSignal extends Exception
{
    public $value;

    public function __construct($value)
    {
        parent::__construct('');
        $this->value = $value;
    }
}

class PHPY_BreakSignal extends Exception {}
class PHPY_ContinueSignal extends Exception {}

class PHPY_Env
{
    private $values = array();
    private $parent;
    private $globals = array();
    private $globalScope = false;
    private $writeThroughParent = false;

    public function __construct($parent = null)
    {
        $this->parent = $parent;
    }

    public function define($name, $value)
    {
        if ($this->writeThroughParent && $this->parent !== null) {
            return $this->parent->define($name, $value);
        }
        $this->values[$name] = $value;
        return $value;
    }

    public function set($name, $value)
    {
        if (isset($this->globals[$name]) && $this->parent !== null) {
            return $this->parent->set($name, $value);
        }
        if ($this->writeThroughParent && $this->parent !== null) {
            return $this->parent->set($name, $value);
        }
        $this->values[$name] = $value;
        return $value;
    }

    public function declareGlobal($name)
    {
        $this->globals[$name] = true;
    }

    public function get($name)
    {
        if (array_key_exists($name, $this->values)) {
            if ($this->values[$name] instanceof PHPY_UnboundLocal) {
                throw new PHPY_Error("UnboundLocalError: local variable '" . $name . "' referenced before assignment");
            }
            return $this->values[$name];
        }
        if ($this->parent !== null) {
            return $this->parent->get($name);
        }
        throw new PHPY_Error("NameError: name '" . $name . "' is not defined");
    }

    public function hasLocal($name)
    {
        return array_key_exists($name, $this->values);
    }

    public function delete($name)
    {
        if (array_key_exists($name, $this->values)) {
            unset($this->values[$name]);
            return;
        }
        throw new PHPY_Error("NameError: name '" . $name . "' is not defined");
    }

    public function exportValues()
    {
        return $this->values;
    }

    public function setGlobalScope($value = true)
    {
        $this->globalScope = $value;
    }

    public function setWriteThroughParent($value = true)
    {
        $this->writeThroughParent = $value;
    }

    public function isGlobalScope()
    {
        return $this->globalScope;
    }

    public function parentEnv()
    {
        return $this->parent;
    }
}

class PHPY_Function
{
    private $name;
    private $params;
    private $body;
    private $closure;
    private $interpreter;
    private $localNames = array();
    private $globalNames = array();
    private $defaultValues = array();
    public $doc = null;
    private $isGenerator = false;

    public function __construct($name, $params, $body, $closure, $interpreter)
    {
        $this->name = $name;
        $this->params = $params;
        $this->body = $body;
        $this->closure = $closure;
        $this->interpreter = $interpreter;
        $this->collectScopeNames($body, $this->localNames, $this->globalNames);
        $this->isGenerator = $this->containsYield($body);
        foreach ($this->params as $i => $spec) {
            if (isset($spec['default']) && $spec['default'] !== null) {
                $this->defaultValues[$i] = $this->interpreter->evalInEnv($spec['default'], $this->closure);
            }
        }
        if (isset($body[0]) && $body[0]['type'] === 'expr' && $body[0]['expr']['type'] === 'literal' && is_string($body[0]['expr']['value'])) {
            $this->doc = $body[0]['expr']['value'];
        }
    }

    public function getName()
    {
        return $this->name;
    }

    public function isGeneratorFunction()
    {
        return $this->isGenerator;
    }

    public function call($args)
    {
        $pos = array();
        $kw = array();
        foreach ($args as $arg) {
            if (is_array($arg) && isset($arg['__phpy_kwarg__'])) {
                $kw[$arg['name']] = $arg['value'];
            } else {
                $pos[] = $arg;
            }
        }

        $env = new PHPY_Env($this->closure);
        foreach ($this->localNames as $name => $_) {
            if (!isset($this->globalNames[$name])) {
                $env->define($name, new PHPY_UnboundLocal($name));
            }
        }
        $posIndex = 0;
        $seenVararg = false;
        foreach ($this->params as $i => $spec) {
            if ($spec['kind'] === 'vararg') {
                $seenVararg = true;
                $env->define($spec['name'], new PHPY_Tuple(array_slice($pos, $posIndex)));
                $posIndex = count($pos);
                continue;
            }
            if ($spec['kind'] === 'kwarg') {
                $env->define($spec['name'], new PHPY_Dict($kw));
                $kw = array();
                continue;
            }
            if (!$seenVararg && $posIndex < count($pos)) {
                $env->define($spec['name'], $pos[$posIndex++]);
            } elseif (array_key_exists($spec['name'], $kw)) {
                $env->define($spec['name'], $kw[$spec['name']]);
                unset($kw[$spec['name']]);
            } elseif ($spec['default'] !== null) {
                $env->define($spec['name'], $this->defaultValues[$i]);
            } else {
                throw new PHPY_Error("TypeError: " . $this->name . "() missing argument " . $spec['name']);
            }
        }
        if ($posIndex < count($pos)) {
            throw new PHPY_Error("TypeError: " . $this->name . "() got too many positional arguments");
        }
        if ($kw) {
            $names = implode(', ', array_keys($kw));
            throw new PHPY_Error("TypeError: " . $this->name . "() got unexpected keyword argument " . $names);
        }

        if ($this->isGenerator) {
            return $this->interpreter->makeGenerator($this->body, $env);
        }

        try {
            $this->interpreter->execBlock($this->body, $env);
        } catch (PHPY_ReturnSignal $ret) {
            return $ret->value;
        }
        return null;
    }

    private function containsYield($node)
    {
        if (!is_array($node)) {
            return false;
        }
        if (isset($node['type']) && ($node['type'] === 'yield' || $node['type'] === 'yield_from' || $node['type'] === 'yield_expr' || $node['type'] === 'yield_from_expr')) {
            return true;
        }
        if (isset($node['type']) && ($node['type'] === 'function' || $node['type'] === 'class')) {
            return false;
        }
        foreach ($node as $value) {
            if ($this->containsYield($value)) {
                return true;
            }
        }
        return false;
    }

    private function collectScopeNames($statements, &$locals, &$globals)
    {
        foreach ($statements as $stmt) {
            switch ($stmt['type']) {
                case 'global':
                    foreach ($stmt['names'] as $name) {
                        $globals[$name] = true;
                        unset($locals[$name]);
                    }
                    break;
                case 'function':
                case 'class':
                    $locals[$stmt['name']] = true;
                    break;
                case 'import':
                    foreach ($stmt['names'] as $entry) {
                        if (isset($entry[0]) && $entry[0] !== '*') {
                            $locals[$entry[0]] = true;
                        }
                    }
                    break;
                case 'assign_many':
                    foreach ($stmt['targets'] as $target) {
                        $this->collectTargetNames($target, $locals);
                    }
                    break;
                case 'annassign':
                case 'augassign':
                    $this->collectTargetNames($stmt['target'], $locals);
                    break;
                case 'for':
                    $this->collectTargetNames($stmt['target'], $locals);
                    $this->collectScopeNames($stmt['body'], $locals, $globals);
                    if ($stmt['else'] !== null) {
                        $this->collectScopeNames($stmt['else'], $locals, $globals);
                    }
                    break;
                case 'if':
                    foreach ($stmt['branches'] as $branch) {
                        $this->collectScopeNames($branch[1], $locals, $globals);
                    }
                    if ($stmt['else'] !== null) {
                        $this->collectScopeNames($stmt['else'], $locals, $globals);
                    }
                    break;
                case 'while':
                    $this->collectScopeNames($stmt['body'], $locals, $globals);
                    if ($stmt['else'] !== null) {
                        $this->collectScopeNames($stmt['else'], $locals, $globals);
                    }
                    break;
                case 'try':
                    $this->collectScopeNames($stmt['body'], $locals, $globals);
                    foreach ($stmt['handlers'] as $handler) {
                        if ($handler['alias'] !== null) {
                            $locals[$handler['alias']] = true;
                        }
                        $this->collectScopeNames($handler['body'], $locals, $globals);
                    }
                    if ($stmt['finally'] !== null) {
                        $this->collectScopeNames($stmt['finally'], $locals, $globals);
                    }
                    break;
                case 'match':
                    foreach ($stmt['cases'] as $case) {
                        $this->collectScopeNames($case['body'], $locals, $globals);
                    }
                    break;
            }
        }
        foreach ($globals as $name => $_) {
            unset($locals[$name]);
        }
    }

    private function collectTargetNames($target, &$locals)
    {
        if ($target['type'] === 'name') {
            $locals[$target['name']] = true;
            return;
        }
        if (($target['type'] === 'list' || $target['type'] === 'tuple') && isset($target['items'])) {
            foreach ($target['items'] as $item) {
                $this->collectTargetNames($item, $locals);
            }
        }
    }
}

class PHPY_Lambda
{
    private $params;
    private $expr;
    private $closure;
    private $interpreter;

    public function __construct($params, $expr, $closure, $interpreter)
    {
        $this->params = $params;
        $this->expr = $expr;
        $this->closure = $closure;
        $this->interpreter = $interpreter;
    }

    public function call($args)
    {
        $env = new PHPY_Env($this->closure);
        $pos = 0;
        foreach ($this->params as $param) {
            if (is_array($param) && $param['kind'] === 'vararg') {
                $env->define($param['name'], new PHPY_Tuple(array_slice($args, $pos)));
                $pos = count($args);
                continue;
            }
            if ($pos >= count($args)) {
                throw new PHPY_Error('TypeError: lambda argument mismatch');
            }
            $env->define($param, $args[$pos++]);
        }
        if ($pos !== count($args)) {
            throw new PHPY_Error('TypeError: lambda argument mismatch');
        }
        return $this->interpreter->evalInEnv($this->expr, $env);
    }
}

class PHPY_Lexer
{
    private $source;
    private $tokens = array();
    private $indents = array(0);
    private $brackets = 0;
    private $keywords = array(
        'if' => 'IF', 'elif' => 'ELIF', 'else' => 'ELSE',
        'while' => 'WHILE', 'for' => 'FOR', 'in' => 'IN',
        'def' => 'DEF', 'class' => 'CLASS', 'return' => 'RETURN', 'global' => 'GLOBAL',
        'try' => 'TRY', 'except' => 'EXCEPT', 'finally' => 'FINALLY',
        'lambda' => 'LAMBDA',
        'as' => 'AS', 'from' => 'FROM', 'import' => 'IMPORT',
        'raise' => 'RAISE', 'with' => 'WITH', 'yield' => 'YIELD',
        'True' => 'TRUE', 'False' => 'FALSE', 'None' => 'NONE',
        'and' => 'AND', 'or' => 'OR', 'not' => 'NOT',
        'is' => 'IS', 'assert' => 'ASSERT',
        'del' => 'DEL',
        'break' => 'BREAK', 'continue' => 'CONTINUE', 'pass' => 'PASS',
    );

    public function __construct($source)
    {
        $this->source = str_replace(array("\r\n", "\r"), "\n", $source);
        $this->source = $this->foldTripleQuotedStrings($this->source);
        $this->source = preg_replace("/\\\\\n[ \t]*/", "", $this->source);
    }

    private function foldTripleQuotedStrings($source)
    {
        return preg_replace_callback('/([rRfFbBuU]{0,2})([\'"]{3})(.*?)(\2)/s', array($this, 'foldTripleQuotedStringMatch'), $source);
    }

    private function foldTripleQuotedStringMatch($m)
    {
        $prefix = $m[1];
        $quote = $m[2][0];
        $body = $m[3];
        $body = str_replace(array("\\", $quote, "\n", "\r"), array("\\\\", "\\" . $quote, "\\n", ""), $body);
        $prefix = preg_replace('/[rR]/', '', $prefix);
        return $prefix . $quote . $body . $quote;
    }

    private function isIdentStart($c)
    {
        return $c === '_' || ctype_alpha($c) || ord($c) >= 128;
    }

    private function isIdentPart($c)
    {
        return $c === '_' || ctype_alnum($c) || ord($c) >= 128;
    }

    public function tokenize()
    {
        $lines = explode("\n", $this->source);
        foreach ($lines as $lineIndex => $line) {
            $lineNo = $lineIndex + 1;
            $raw = rtrim($line, "\n");
            if (trim($raw) === '' || preg_match('/^\s*#/', $raw)) {
                continue;
            }

            $indent = $this->countIndent($raw);
            if ($this->brackets === 0) {
                $this->emitIndentation($indent, $lineNo);
            }
            $this->tokenizeLine(substr($raw, strlen($this->leadingWhitespace($raw))), $lineNo, $indent + 1);
            if ($this->brackets === 0) {
                $this->tokens[] = new PHPY_Token('NEWLINE', "\n", $lineNo, strlen($raw) + 1);
            }
        }

        while (count($this->indents) > 1) {
            array_pop($this->indents);
            $this->tokens[] = new PHPY_Token('DEDENT', '', count($lines), 1);
        }

        $this->tokens[] = new PHPY_Token('EOF', '', count($lines), 1);
        return $this->tokens;
    }

    private function leadingWhitespace($line)
    {
        preg_match('/^[ \t]*/', $line, $m);
        return $m[0];
    }

    private function countIndent($line)
    {
        $ws = $this->leadingWhitespace($line);
        $count = 0;
        for ($i = 0; $i < strlen($ws); $i++) {
            $count += ($ws[$i] === "\t") ? 4 : 1;
        }
        return $count;
    }

    private function emitIndentation($indent, $lineNo)
    {
        $current = $this->indents[count($this->indents) - 1];
        if ($indent > $current) {
            $this->indents[] = $indent;
            $this->tokens[] = new PHPY_Token('INDENT', '', $lineNo, 1);
            return;
        }

        while ($indent < $current) {
            array_pop($this->indents);
            $this->tokens[] = new PHPY_Token('DEDENT', '', $lineNo, 1);
            $current = $this->indents[count($this->indents) - 1];
        }

        if ($indent !== $current) {
            throw new PHPY_Error("IndentationError at line " . $lineNo);
        }
    }

    private function tokenizeLine($line, $lineNo, $baseCol)
    {
        $i = 0;
        $len = strlen($line);
        while ($i < $len) {
            $c = $line[$i];
            $col = $baseCol + $i;

            if ($c === ' ' || $c === "\t") {
                $i++;
                continue;
            }
            if ($c === '#') {
                break;
            }
            if (substr($line, $i, 3) === '...') {
                $this->tokens[] = new PHPY_Token('ELLIPSIS', '...', $lineNo, $col);
                $i += 3;
                continue;
            }
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $len && ctype_digit($line[$i + 1]))) {
                $rest = substr($line, $i);
                if (!preg_match('/^(0[xX][0-9a-fA-F_]+|0[oO][0-7_]+|0[bB][01_]+|((\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?))/', $rest, $m)) {
                    throw new PHPY_Error("SyntaxError: invalid number at line " . $lineNo);
                }
                $text = str_replace('_', '', $m[1]);
                if (preg_match('/^0[xX]/', $text)) {
                    $digits = substr($text, 2);
                    $value = $this->parseIntegerLiteral($digits, 16);
                } elseif (preg_match('/^0[oO]/', $text)) {
                    $value = $this->parseIntegerLiteral(substr($text, 2), 8);
                } elseif (preg_match('/^0[bB]/', $text)) {
                    $value = $this->parseIntegerLiteral(substr($text, 2), 2);
                } else {
                    $value = (strpos($text, '.') === false && stripos($text, 'e') === false) ? $this->parseIntegerLiteral($text, 10) : floatval($text);
                }
                $i += strlen($m[1]);
                $this->tokens[] = new PHPY_Token('NUMBER', $value, $lineNo, $col);
                continue;
            }
            if ($this->isIdentStart($c)) {
                $start = $i;
                while ($i < $len && $this->isIdentPart($line[$i])) {
                    $i++;
                }
                $text = substr($line, $start, $i - $start);
                if ($i < $len && ($line[$i] === '"' || $line[$i] === "'") && preg_match('/^[rRfFbBuU]{1,2}$/', $text)) {
                    $i = $start;
                    $this->readStringToken($line, $i, $lineNo, $col, $text);
                    continue;
                }
                $type = isset($this->keywords[$text]) ? $this->keywords[$text] : 'NAME';
                $this->tokens[] = new PHPY_Token($type, $text, $lineNo, $col);
                continue;
            }
            if ($c === '"' || $c === "'") {
                $this->readStringToken($line, $i, $lineNo, $col, '');
                continue;
            }

            $two = ($i + 1 < $len) ? substr($line, $i, 2) : '';
            $three = ($i + 2 < $len) ? substr($line, $i, 3) : '';
            if (in_array($three, array('//=', '**=', '<<=', '>>='), true)) {
                $this->tokens[] = new PHPY_Token($three, $three, $lineNo, $col);
                $i += strlen($three);
                continue;
            }
            if (in_array($two, array('==', '!=', '<=', '>=', '+=', '-=', '*=', '/=', '%=', '&=', '|=', '^=', '//', '**', '<<', '>>', ':=', '->'), true)) {
                $this->tokens[] = new PHPY_Token($two, $two, $lineNo, $col);
                $i += 2;
                continue;
            }

            if (strpos('+-*/%=<>()[]{}:,.&|^~;@', $c) !== false) {
                if ($c === '(' || $c === '[' || $c === '{') {
                    $this->brackets++;
                } elseif ($c === ')' || $c === ']' || $c === '}') {
                    $this->brackets--;
                }
                $this->tokens[] = new PHPY_Token($c === ';' ? 'NEWLINE' : $c, $c, $lineNo, $col);
                $i++;
                continue;
            }

            throw new PHPY_Error("SyntaxError: unexpected character '" . $c . "' at line " . $lineNo);
        }
    }

    private function parseIntegerLiteral($digits, $base)
    {
        if (PHP_INT_SIZE >= 8) {
            return intval($digits, $base);
        }
        $value = 0.0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $ch = strtolower($digits[$i]);
            $digit = ctype_digit($ch) ? (int)$ch : (ord($ch) - ord('a') + 10);
            $value = $value * $base + $digit;
        }
        if ($value <= PHP_INT_MAX) {
            return (int)$value;
        }
        return $value;
    }

    private function readStringToken($line, &$i, $lineNo, $col, $prefix)
    {
        $len = strlen($line);
        if ($prefix !== '') {
            $i += strlen($prefix);
        }
        $quote = $line[$i];
        $raw = stripos($prefix, 'r') !== false;
        $fstr = stripos($prefix, 'f') !== false;
        $bytes = stripos($prefix, 'b') !== false && !$fstr;
        $i++;
        $value = '';
        while ($i < $len && $line[$i] !== $quote) {
            if ($fstr && ($line[$i] === '{' || $line[$i] === '}') && $i + 1 < $len && $line[$i + 1] === $line[$i]) {
                $value .= $line[$i] . $line[$i + 1];
                $i += 2;
                continue;
            }
            if ($fstr && $line[$i] === '{' && !($i + 1 < $len && $line[$i + 1] === '{')) {
                $this->readFStringExpressionText($line, $i, $quote, $value);
                continue;
            }
            if (!$raw && $line[$i] === '\\') {
                $i++;
                if ($i >= $len) {
                    break;
                }
                $esc = $line[$i];
                if ($esc === 'x' && $i + 2 < $len && ctype_xdigit($line[$i + 1]) && ctype_xdigit($line[$i + 2])) {
                    $value .= chr(hexdec(substr($line, $i + 1, 2)));
                    $i += 3;
                    continue;
                }
                $map = array('n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 'a' => "\x07", 'f' => "\x0c", 'v' => "\x0b", '0' => "\x00", '\\' => '\\', '"' => '"', "'" => "'");
                $value .= isset($map[$esc]) ? $map[$esc] : $esc;
                $i++;
                continue;
            }
            $value .= $line[$i];
            $i++;
        }
        if ($i >= $len || $line[$i] !== $quote) {
            throw new PHPY_Error("SyntaxError: unterminated string at line " . $lineNo);
        }
        $i++;
        $this->tokens[] = new PHPY_Token($fstr ? 'FSTRING' : 'STRING', $bytes ? new PHPY_Bytes($value) : $value, $lineNo, $col);
    }

    private function readFStringExpressionText($line, &$i, $outerQuote, &$value)
    {
        $len = strlen($line);
        $depth = 0;
        while ($i < $len) {
            $ch = $line[$i];
            $value .= $ch;
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                while ($i < $len) {
                    $c = $line[$i];
                    $value .= $c;
                    if ($c === '\\') {
                        $i++;
                        if ($i < $len) {
                            $value .= $line[$i];
                            $i++;
                        }
                        continue;
                    }
                    $i++;
                    if ($c === $quote) {
                        break;
                    }
                }
                continue;
            }
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                $i++;
                if ($depth <= 0) {
                    return;
                }
                continue;
            }
            $i++;
        }
    }
}

class PHPY_Parser
{
    private $tokens;
    private $pos = 0;

    public function __construct($tokens)
    {
        $this->tokens = $tokens;
    }

    public function parse()
    {
        return array('type' => 'module', 'body' => $this->parseStatements(array('EOF')));
    }

    public function parseExpressionOnly()
    {
        return $this->expression();
    }

    private function parseStatements($endTypes)
    {
        $body = array();
        while (!$this->checkAny($endTypes) && !$this->check('EOF')) {
            if ($this->match('NEWLINE')) {
                continue;
            }
            $body[] = $this->statement();
        }
        return $body;
    }

    private function statement()
    {
        if ($this->match('@')) {
            return $this->decoratedStatement();
        }
        if ($this->match('IF')) {
            return $this->ifStatement();
        }
        if ($this->match('WHILE')) {
            return $this->whileStatement();
        }
        if ($this->match('WITH')) {
            return $this->withStatement();
        }
        if ($this->match('FOR')) {
            return $this->forStatement();
        }
        if ($this->match('DEF')) {
            return $this->functionStatement();
        }
        if ($this->match('CLASS')) {
            return $this->classStatement();
        }
        if ($this->check('NAME') && $this->peek()->value === 'match' && !$this->checkNext('=') && !$this->checkNext(':=') && !$this->checkNext('.')) {
            $this->advance();
            return $this->matchStatement();
        }
        if ($this->match('IMPORT')) {
            return $this->importStatement(false);
        }
        if ($this->match('FROM')) {
            return $this->importStatement(true);
        }
        if ($this->match('RAISE')) {
            $expr = $this->check('NEWLINE') ? null : $this->expression();
            $this->consumeLine();
            return array('type' => 'raise', 'expr' => $expr);
        }
        if ($this->match('YIELD')) {
            if ($this->match('FROM')) {
                $expr = $this->expression();
                $this->consumeLine();
                return array('type' => 'yield_from', 'expr' => $expr);
            }
            $expr = $this->check('NEWLINE') ? null : $this->expression();
            $this->consumeLine();
            return array('type' => 'yield', 'expr' => $expr);
        }
        if ($this->match('TRY')) {
            return $this->tryStatement();
        }
        if ($this->match('RETURN')) {
            $expr = $this->check('NEWLINE') ? null : $this->expression();
            $this->consumeLine();
            return array('type' => 'return', 'value' => $expr);
        }
        if ($this->match('ASSERT')) {
            $line = $this->previous()->line;
            $expr = $this->ifExpr();
            $message = null;
            if ($this->match(',')) {
                $message = $this->expression();
            }
            $this->consumeLine();
            return array('type' => 'assert', 'expr' => $expr, 'message' => $message, 'line' => $line);
        }
        if ($this->match('DEL')) {
            $target = $this->expression();
            $this->consumeLine();
            return array('type' => 'del', 'target' => $target);
        }
        if ($this->match('GLOBAL')) {
            $names = array();
            do {
                $names[] = $this->consume('NAME', 'Expected global name')->value;
            } while ($this->match(','));
            $this->consumeLine();
            return array('type' => 'global', 'names' => $names);
        }
        if ($this->match('BREAK')) {
            $this->consumeLine();
            return array('type' => 'break');
        }
        if ($this->match('CONTINUE')) {
            $this->consumeLine();
            return array('type' => 'continue');
        }
        if ($this->match('PASS')) {
            $this->consumeLine();
            return array('type' => 'pass');
        }

        $expr = $this->expression();
        if ($this->match('=')) {
            $targets = array($expr);
            $value = $this->expression();
            while ($this->match('=')) {
                $targets[] = $value;
                $value = $this->expression();
            }
            $this->consumeLine();
            return array('type' => 'assign_many', 'targets' => $targets, 'value' => $value);
        }
        if ($this->match(':')) {
            $isAnnotatedName = $expr['type'] === 'name';
            $this->skipTypeAnnotation(array('=', 'NEWLINE', 'EOF'));
            if ($this->match('=')) {
                $value = $this->expression();
                $this->consumeLine();
                if ($isAnnotatedName) {
                    return array('type' => 'annassign', 'target' => $expr, 'value' => $value);
                }
                return array('type' => 'assign_many', 'targets' => array($expr), 'value' => $value);
            }
            $this->consumeLine();
            if ($isAnnotatedName) {
                return array('type' => 'annassign', 'target' => $expr, 'value' => null);
            }
            return array('type' => 'pass');
        }
        foreach (array('+=', '-=', '*=', '/=', '//=', '%=', '&=', '|=', '^=', '<<=', '>>=', '**=') as $op) {
            if ($this->match($op)) {
                $value = $this->expression();
                $this->consumeLine();
                return array('type' => 'augassign', 'target' => $expr, 'op' => substr($op, 0, -1), 'value' => $value);
            }
        }
        $this->consumeLine();
        return array('type' => 'expr', 'expr' => $expr);
    }

    private function ifStatement()
    {
        $branches = array();
        $cond = $this->expression();
        $this->consume(':', "Expected ':' after if condition");
        $branches[] = array($cond, $this->block());

        while ($this->match('ELIF')) {
            $cond = $this->expression();
            $this->consume(':', "Expected ':' after elif condition");
            $branches[] = array($cond, $this->block());
        }

        $elseBody = null;
        if ($this->match('ELSE')) {
            $this->consume(':', "Expected ':' after else");
            $elseBody = $this->block();
        }

        return array('type' => 'if', 'branches' => $branches, 'else' => $elseBody);
    }

    private function whileStatement()
    {
        $cond = $this->expression();
        $this->consume(':', "Expected ':' after while condition");
        $body = $this->block();
        $elseBody = null;
        if ($this->match('ELSE')) {
            $this->consume(':', "Expected ':' after else");
            $elseBody = $this->block();
        }
        return array('type' => 'while', 'cond' => $cond, 'body' => $body, 'else' => $elseBody);
    }

    private function forStatement()
    {
        $target = $this->forTarget();
        $this->consume('IN', "Expected 'in' in for statement");
        $iter = $this->expression();
        $this->consume(':', "Expected ':' after for statement");
        $body = $this->block();
        $elseBody = null;
        if ($this->match('ELSE')) {
            $this->consume(':', "Expected ':' after else");
            $elseBody = $this->block();
        }
        return array('type' => 'for', 'target' => $target, 'iter' => $iter, 'body' => $body, 'else' => $elseBody);
    }

    private function forTarget()
    {
        $items = array();
        $items[] = array('type' => 'name', 'name' => $this->consume('NAME', 'Expected loop variable')->value);
        while ($this->match(',')) {
            $items[] = array('type' => 'name', 'name' => $this->consume('NAME', 'Expected loop variable')->value);
        }
        return count($items) === 1 ? $items[0] : array('type' => 'tuple', 'items' => $items);
    }

    private function functionStatement()
    {
        $name = $this->consume('NAME', 'Expected function name')->value;
        if ($this->match('[')) {
            $this->skipBracketBody('[', ']');
        }
        $this->consume('(', "Expected '(' after function name");
        $params = array();
        if (!$this->check(')')) {
            do {
                if ($this->check(')')) {
                    break;
                }
                $kind = 'normal';
                if ($this->match('**')) {
                    $kind = 'kwarg';
                } elseif ($this->match('*')) {
                    $kind = 'vararg';
                }
                $paramName = $this->consume('NAME', 'Expected parameter name')->value;
                if ($this->match(':')) {
                    $this->skipTypeAnnotation(array('=', ',', ')', 'EOF'));
                }
                $default = null;
                if ($this->match('=')) {
                    $default = $this->ifExpr();
                }
                $params[] = array('name' => $paramName, 'kind' => $kind, 'default' => $default);
            } while ($this->match(','));
        }
        $this->consume(')', "Expected ')' after parameters");
        if ($this->match('->')) {
            $this->skipTypeAnnotation(array(':', 'EOF'));
        }
        $this->consume(':', "Expected ':' after function header");
        return array('type' => 'function', 'name' => $name, 'params' => $params, 'body' => $this->block(), 'decorators' => array());
    }

    private function classStatement()
    {
        $name = $this->consume('NAME', 'Expected class name')->value;
        $bases = array();
        if ($this->match('[')) {
            $this->skipBracketBody('[', ']');
        }
        if ($this->match('(')) {
            if (!$this->check(')')) {
                do {
                    if ($this->check(')')) {
                        break;
                    }
                    $bases[] = $this->expression();
                } while ($this->match(','));
            }
            $this->consume(')', "Expected ')' after class bases");
        } else {
            while (!$this->check(':') && !$this->check('EOF')) {
                $this->advance();
            }
        }
        $this->consume(':', "Expected ':' after class header");
        $body = $this->block();
        return array('type' => 'class', 'name' => $name, 'bases' => $bases, 'body' => $body, 'decorators' => array());
    }

    private function skipBracketBody($open, $close)
    {
        $depth = 1;
        while ($depth > 0 && !$this->check('EOF')) {
            if ($this->match($open)) {
                $depth++;
                continue;
            }
            if ($this->match($close)) {
                $depth--;
                continue;
            }
            $this->advance();
        }
    }

    private function skipTypeAnnotation($stopTypes)
    {
        $depth = 0;
        while (!$this->check('EOF')) {
            if ($depth === 0 && $this->checkAny($stopTypes)) {
                return;
            }
            if ($this->check('(') || $this->check('[') || $this->check('{')) {
                $depth++;
                $this->advance();
                continue;
            }
            if ($this->check(')') || $this->check(']') || $this->check('}')) {
                if ($depth === 0) {
                    return;
                }
                $depth--;
                $this->advance();
                continue;
            }
            $this->advance();
        }
    }

    private function decoratedStatement()
    {
        $decorators = array();
        do {
            $decorators[] = $this->expression();
            $this->consumeLine();
        } while ($this->match('@'));

        if ($this->match('DEF')) {
            $node = $this->functionStatement();
        } elseif ($this->match('CLASS')) {
            $node = $this->classStatement();
        } else {
            throw new PHPY_Error('SyntaxError: decorators must be followed by function or class');
        }
        $node['decorators'] = $decorators;
        return $node;
    }

    private function tryStatement()
    {
        $this->consume(':', "Expected ':' after try");
        $body = $this->block();
        $handlers = array();
        while ($this->match('EXCEPT')) {
            $expr = null;
            $alias = null;
            if (!$this->check(':')) {
                $expr = $this->expression();
                if ($this->match('AS')) {
                    $alias = $this->consume('NAME', 'Expected exception alias')->value;
                }
            }
            $this->consume(':', "Expected ':' after except");
            $handlers[] = array('expr' => $expr, 'alias' => $alias, 'body' => $this->block());
        }
        $finally = null;
        if ($this->match('FINALLY')) {
            $this->consume(':', "Expected ':' after finally");
            $finally = $this->block();
        }
        return array('type' => 'try', 'body' => $body, 'handlers' => $handlers, 'finally' => $finally);
    }

    private function withStatement()
    {
        $expr = $this->expression();
        $target = null;
        if ($this->match('AS')) {
            $target = $this->forTarget();
        }
        $this->consume(':', "Expected ':' after with statement");
        return array('type' => 'with', 'expr' => $expr, 'target' => $target, 'body' => $this->block());
    }

    private function importStatement($from)
    {
        $names = array();
        if ($from) {
            $parts = array();
            while (!$this->check('IMPORT') && !$this->check('NEWLINE') && !$this->check('EOF')) {
                if ($this->check('NAME')) {
                    $parts[] = $this->advance()->value;
                } else {
                    $this->advance();
                }
            }
            $module = implode('.', $parts);
            $this->consume('IMPORT', "Expected 'import' after module name");
            while (!$this->check('NEWLINE') && !$this->check('EOF')) {
                if ($this->match(',') || $this->match('(') || $this->match(')')) {
                    continue;
                }
                if ($this->match('*')) {
                    $names[] = array('*', $module . '.*', $module, '*');
                    continue;
                }
                if ($this->check('NAME')) {
                    $name = $this->advance()->value;
                    $alias = $name;
                    if ($this->match('AS')) {
                        $alias = $this->consume('NAME', 'Expected import alias')->value;
                    }
                    $names[] = array($alias, $module === '' ? $name : $module . '.' . $name, $module, $name);
                    continue;
                }
                $this->advance();
            }
            $this->consumeLine();
            return array('type' => 'import', 'from' => true, 'names' => $names);
        }
        while (!$this->check('NEWLINE') && !$this->check('EOF')) {
            if ($this->match(',')) {
                continue;
            }
            if ($this->check('NAME')) {
                $name = $this->advance()->value;
                while ($this->match('.')) {
                    $name .= '.' . $this->consume('NAME', 'Expected module name')->value;
                }
                if ($this->match('AS')) {
                    $alias = $this->consume('NAME', 'Expected import alias')->value;
                } else {
                    $parts = explode('.', $name);
                    $alias = $parts[0];
                }
                $names[] = array($alias, $name);
                continue;
            }
            $this->advance();
        }
        $this->consumeLine();
        return array('type' => 'import', 'from' => false, 'names' => $names);
    }

    private function matchStatement()
    {
        $subject = $this->expression();
        $this->consume(':', "Expected ':' after match subject");
        $this->consume('NEWLINE', 'Expected newline before match block');
        $this->consume('INDENT', 'Expected indented match block');
        $cases = array();
        while ($this->check('NAME') && $this->peek()->value === 'case') {
            $this->advance();
            $wildcard = false;
            if ($this->check('NAME') && $this->peek()->value === '_') {
                $this->advance();
                $pattern = null;
                $wildcard = true;
            } else {
                $pattern = $this->expression();
            }
            $this->consume(':', "Expected ':' after case pattern");
            $cases[] = array('pattern' => $pattern, 'wildcard' => $wildcard, 'body' => $this->block());
        }
        $this->consume('DEDENT', 'Expected end of match block');
        return array('type' => 'match', 'subject' => $subject, 'cases' => $cases);
    }

    private function block()
    {
        if (!$this->check('NEWLINE')) {
            return array($this->statement());
        }
        $this->consume('NEWLINE', 'Expected newline before indented block');
        $this->consume('INDENT', 'Expected indented block');
        $body = $this->parseStatements(array('DEDENT'));
        $this->consume('DEDENT', 'Expected end of indented block');
        return $body;
    }

    private function expression()
    {
        $expr = $this->ifExpr();
        if ($this->match(',')) {
            $items = array($expr);
            while (!$this->check('NEWLINE') && !$this->check('DEDENT') && !$this->check('EOF') && !$this->check(')') && !$this->check(']') && !$this->check('}') && !$this->check('IN')) {
                if ($this->check('=')) {
                    break;
                }
                if ($this->match('*')) {
                    $items[] = array('type' => 'star', 'value' => $this->ifExpr());
                } else {
                    $items[] = $this->ifExpr();
                }
                if (!$this->match(',')) {
                    break;
                }
            }
            return array('type' => 'tuple', 'items' => $items);
        }
        return $expr;
    }

    private function ifExpr()
    {
        if ($this->match('LAMBDA')) {
            $params = array();
            if (!$this->check(':')) {
                do {
                    if ($this->match('*')) {
                        $params[] = array('kind' => 'vararg', 'name' => $this->consume('NAME', 'Expected lambda parameter')->value);
                    } else {
                        $params[] = $this->consume('NAME', 'Expected lambda parameter')->value;
                    }
                } while ($this->match(','));
            }
            $this->consume(':', "Expected ':' after lambda parameters");
            return array('type' => 'lambda', 'params' => $params, 'expr' => $this->ifExpr());
        }
        $expr = $this->orExpr();
        if ($expr['type'] === 'name' && $this->match(':=')) {
            return array('type' => 'walrus', 'name' => $expr['name'], 'value' => $this->ifExpr());
        }
        if ($this->match('IF')) {
            $cond = $this->orExpr();
            $this->consume('ELSE', "Expected 'else' in conditional expression");
            $else = $this->ifExpr();
            return array('type' => 'ifexpr', 'cond' => $cond, 'then' => $expr, 'else' => $else);
        }
        return $expr;
    }

    private function orExpr()
    {
        $expr = $this->andExpr();
        while ($this->match('OR')) {
            $expr = array('type' => 'binary', 'op' => 'or', 'left' => $expr, 'right' => $this->andExpr());
        }
        return $expr;
    }

    private function andExpr()
    {
        $expr = $this->notExpr();
        while ($this->match('AND')) {
            $expr = array('type' => 'binary', 'op' => 'and', 'left' => $expr, 'right' => $this->notExpr());
        }
        return $expr;
    }

    private function notExpr()
    {
        if ($this->match('NOT')) {
            return array('type' => 'unary', 'op' => 'not', 'expr' => $this->notExpr());
        }
        return $this->comparison();
    }

    private function comparison()
    {
        $expr = $this->bitOr();
        $ops = array();
        while ($this->matchAny(array('==', '!=', '<', '>', '<=', '>=', 'IN', 'IS', 'NOT'))) {
            $op = $this->previous()->type;
            if ($op === 'IN') {
                $op = 'in';
            } elseif ($op === 'NOT') {
                $this->consume('IN', "Expected 'in' after 'not'");
                $op = 'not in';
            } elseif ($op === 'IS') {
                if ($this->match('NOT')) {
                    $op = 'is not';
                } else {
                    $op = 'is';
                }
            }
            $ops[] = array($op, $this->bitOr());
        }
        if ($ops) {
            return array('type' => 'compare', 'left' => $expr, 'ops' => $ops);
        }
        return $expr;
    }

    private function bitOr()
    {
        $expr = $this->bitXor();
        while ($this->match('|')) {
            $expr = array('type' => 'binary', 'op' => '|', 'left' => $expr, 'right' => $this->bitXor());
        }
        return $expr;
    }

    private function bitXor()
    {
        $expr = $this->bitAnd();
        while ($this->match('^')) {
            $expr = array('type' => 'binary', 'op' => '^', 'left' => $expr, 'right' => $this->bitAnd());
        }
        return $expr;
    }

    private function bitAnd()
    {
        $expr = $this->shift();
        while ($this->match('&')) {
            $expr = array('type' => 'binary', 'op' => '&', 'left' => $expr, 'right' => $this->shift());
        }
        return $expr;
    }

    private function shift()
    {
        $expr = $this->term();
        while ($this->matchAny(array('<<', '>>'))) {
            $op = $this->previous()->type;
            $expr = array('type' => 'binary', 'op' => $op, 'left' => $expr, 'right' => $this->term());
        }
        return $expr;
    }

    private function term()
    {
        $expr = $this->factor();
        while ($this->matchAny(array('+', '-'))) {
            $op = $this->previous()->type;
            $expr = array('type' => 'binary', 'op' => $op, 'left' => $expr, 'right' => $this->factor());
        }
        return $expr;
    }

    private function factor()
    {
        $expr = $this->unary();
        while ($this->matchAny(array('*', '/', '//', '%'))) {
            $op = $this->previous()->type;
            $expr = array('type' => 'binary', 'op' => $op, 'left' => $expr, 'right' => $this->unary());
        }
        return $expr;
    }

    private function power()
    {
        $expr = $this->call();
        if ($this->match('**')) {
            $expr = array('type' => 'binary', 'op' => '**', 'left' => $expr, 'right' => $this->unary());
        }
        return $expr;
    }

    private function unary()
    {
        if ($this->matchAny(array('+', '-', '~'))) {
            $op = $this->previous()->type;
            return array('type' => 'unary', 'op' => $op, 'expr' => $this->unary());
        }
        return $this->power();
    }

    private function call()
    {
        $expr = $this->primary();
        while (true) {
            if ($this->match('(')) {
                $args = array();
                if (!$this->check(')')) {
                    do {
                        if ($this->check(')')) {
                            break;
                        }
                        if ($this->match('**')) {
                            $args[] = array('type' => 'kwstar', 'value' => $this->ifExpr());
                        } elseif ($this->match('*')) {
                            $args[] = array('type' => 'stararg', 'value' => $this->ifExpr());
                        } elseif ($this->check('NAME') && $this->checkNext('=')) {
                            $name = $this->advance()->value;
                            $this->consume('=', "Expected '=' after keyword argument");
                            $args[] = array('type' => 'kwarg', 'name' => $name, 'value' => $this->ifExpr());
                        } else {
                            $args[] = $this->ifExpr();
                        }
                    } while ($this->match(','));
                }
                $this->consume(')', "Expected ')' after arguments");
                $expr = array('type' => 'call', 'callee' => $expr, 'args' => $args);
                continue;
            }
            if ($this->match('[')) {
                $start = null;
                $end = null;
                $step = null;
                $isSlice = false;
                if (!$this->check(':')) {
                    $start = $this->expression();
                }
                if ($this->match(':')) {
                    $isSlice = true;
                    if (!$this->check(']') && !$this->check(':')) {
                        $end = $this->expression();
                    }
                    if ($this->match(':')) {
                        if (!$this->check(']')) {
                            $step = $this->expression();
                        }
                    }
                }
                $this->consume(']', "Expected ']' after index");
                $expr = $isSlice
                    ? array('type' => 'slice', 'object' => $expr, 'start' => $start, 'end' => $end, 'step' => $step)
                    : array('type' => 'index', 'object' => $expr, 'index' => $start);
                continue;
            }
            if ($this->match('.')) {
                $name = $this->consume('NAME', 'Expected attribute name')->value;
                $expr = array('type' => 'member', 'object' => $expr, 'name' => $name);
                continue;
            }
            break;
        }
        return $expr;
    }

    private function primary()
    {
        if ($this->match('NUMBER')) {
            return array('type' => 'literal', 'value' => $this->previous()->value);
        }
        if ($this->match('STRING')) {
            return array('type' => 'literal', 'value' => $this->previous()->value);
        }
        if ($this->match('FSTRING')) {
            return array('type' => 'fstring', 'value' => $this->previous()->value);
        }
        if ($this->match('YIELD')) {
            if ($this->match('FROM')) {
                return array('type' => 'yield_from_expr', 'expr' => $this->expression());
            }
            if ($this->check('NEWLINE') || $this->check('EOF') || $this->check(')') || $this->check(']') || $this->check('}')) {
                return array('type' => 'yield_expr', 'expr' => null);
            }
            return array('type' => 'yield_expr', 'expr' => $this->expression());
        }
        if ($this->match('TRUE')) {
            return array('type' => 'literal', 'value' => true);
        }
        if ($this->match('FALSE')) {
            return array('type' => 'literal', 'value' => false);
        }
        if ($this->match('NONE')) {
            return array('type' => 'literal', 'value' => null);
        }
        if ($this->match('ELLIPSIS')) {
            return array('type' => 'literal', 'value' => PHPY_Sentinel::ellipsis());
        }
        if ($this->match('NAME')) {
            return array('type' => 'name', 'name' => $this->previous()->value);
        }
        if ($this->match('(')) {
            if ($this->check(')')) {
                $this->advance();
                return array('type' => 'tuple', 'items' => array());
            }
            $expr = $this->expression();
            if ($this->match(',')) {
                $items = array($expr);
                if (!$this->check(')')) {
                    do {
                        $items[] = $this->expression();
                    } while ($this->match(','));
                }
                $this->consume(')', "Expected ')' after tuple");
                return array('type' => 'tuple', 'items' => $items);
            }
            $this->consume(')', "Expected ')' after expression");
            return $expr;
        }
        if ($this->match('[')) {
            $items = array();
            if (!$this->check(']')) {
                $first = $this->ifExpr();
                if ($this->match('FOR')) {
                    $comp = $this->finishComprehension($first);
                    $this->consume(']', "Expected ']' after list comprehension");
                    return array('type' => 'listcomp', 'expr' => $first, 'clauses' => $comp);
                }
                $items[] = $first;
                while ($this->match(',')) {
                    if ($this->check(']')) {
                        break;
                    }
                    $items[] = $this->ifExpr();
                }
            }
            $this->consume(']', "Expected ']' after list");
            return array('type' => 'list', 'items' => $items);
        }
        if ($this->match('{')) {
            $items = array();
            if (!$this->check('}')) {
                $key = $this->ifExpr();
                if (!$this->check(':')) {
                    if ($this->match('FOR')) {
                        $comp = $this->finishComprehension($key);
                        $this->consume('}', "Expected '}' after set comprehension");
                        return array('type' => 'setcomp', 'expr' => $key, 'clauses' => $comp);
                    }
                    $items[] = $key;
                    while ($this->match(',')) {
                        if ($this->check('}')) {
                            break;
                        }
                        $items[] = $this->ifExpr();
                    }
                    $this->consume('}', "Expected '}' after set literal");
                    return array('type' => 'set', 'items' => $items);
                }
                $this->consume(':', "Expected ':' in dict");
                $value = $this->ifExpr();
                if ($this->match('FOR')) {
                    $comp = $this->finishComprehension($value);
                    $this->consume('}', "Expected '}' after dict comprehension");
                    return array('type' => 'dictcomp', 'key' => $key, 'value' => $value, 'clauses' => $comp);
                }
                $items[] = array($key, $value);
                while ($this->match(',')) {
                    if ($this->check('}')) {
                        break;
                    }
                    $key = $this->ifExpr();
                    $this->consume(':', "Expected ':' in dict");
                    $value = $this->ifExpr();
                    $items[] = array($key, $value);
                }
            }
            $this->consume('}', "Expected '}' after dict");
            return array('type' => 'dict', 'items' => $items);
        }

        $t = $this->peek();
        throw new PHPY_Error("SyntaxError at line " . $t->line . ", col " . $t->col . ": unexpected token " . $t->type);
    }

    private function finishComprehension($firstExpr)
    {
        $clauses = array();
        do {
            $target = $this->forTarget();
            $this->consume('IN', "Expected 'in' in comprehension");
            $iter = $this->orExpr();
            $ifs = array();
            while ($this->match('IF')) {
                $ifs[] = $this->orExpr();
            }
            $clauses[] = array('target' => $target, 'iter' => $iter, 'ifs' => $ifs);
        } while ($this->match('FOR'));
        return $clauses;
    }

    private function consumeLine()
    {
        if ($this->check('EOF') || $this->check('DEDENT')) {
            return;
        }
        $this->consume('NEWLINE', 'Expected end of line');
    }

    private function match($type)
    {
        if ($this->check($type)) {
            $this->advance();
            return true;
        }
        return false;
    }

    private function matchAny($types)
    {
        foreach ($types as $type) {
            if ($this->check($type)) {
                $this->advance();
                return true;
            }
        }
        return false;
    }

    private function checkAny($types)
    {
        foreach ($types as $type) {
            if ($this->check($type)) {
                return true;
            }
        }
        return false;
    }

    private function consume($type, $message)
    {
        if ($this->check($type)) {
            return $this->advance();
        }
        $t = $this->peek();
        throw new PHPY_Error("SyntaxError at line " . $t->line . ", col " . $t->col . ": " . $message . ", got " . $t->type);
    }

    private function check($type)
    {
        return $this->peek()->type === $type;
    }

    private function checkNext($type)
    {
        return isset($this->tokens[$this->pos + 1]) && $this->tokens[$this->pos + 1]->type === $type;
    }

    private function advance()
    {
        if (!$this->check('EOF')) {
            $this->pos++;
        }
        return $this->previous();
    }

    private function peek()
    {
        return $this->tokens[$this->pos];
    }

    private function previous()
    {
        return $this->tokens[$this->pos - 1];
    }
}

class PHPY_Interpreter
{
    private $globals;
    private $env;
    private $modules = array();
    private $baseDir;
    private $webResponseCode = 200;
    private $modulePaths = array();
    private $defaultModuleRoots = array();
    private $activeException = null;
    private $yieldCollector = null;
    private $astCache = array();
    private $astCacheLimit = 128;
    private $astCacheEnabled = true;
    private $astCacheClock = 0;
    private $valueFormatter;
    private $interop;
    private $exceptionRuntime;
    private $sortKeyCallable = null;

    public function __construct()
    {
        $this->baseDir = PHPY_Runtime::baseDir();
        $this->defaultModuleRoots = array(
            $this->baseDir . DIRECTORY_SEPARATOR . 'pylib',
            $this->baseDir . DIRECTORY_SEPARATOR . 'pypi',
        );
        foreach ($this->defaultModuleRoots as $root) {
            if (is_dir($root) && !in_array($root, $this->modulePaths, true)) {
                $this->modulePaths[] = $root;
            }
        }
        $this->globals = new PHPY_Env();
        $this->globals->setGlobalScope(true);
        $this->env = $this->globals;
        $this->valueFormatter = new PHPY_ValueFormatter();
        $this->interop = new PHPY_Interop();
        $this->exceptionRuntime = new PHPY_ExceptionRuntime();
        $this->installBuiltins();
    }

    public function addPath($path)
    {
        $real = realpath($path);
        if ($real === false || !is_dir($real)) {
            throw new PHPY_Error('ImportError: path not found: ' . $path);
        }
        if (!in_array($real, $this->modulePaths, true)) {
            $this->modulePaths[] = $real;
        }
        return $this;
    }

    public function setAstCacheEnabled($enabled)
    {
        $this->astCacheEnabled = (bool)$enabled;
        if (!$this->astCacheEnabled) {
            $this->clearAstCache();
        }
        return $this;
    }

    public function setAstCacheLimit($limit)
    {
        $this->astCacheLimit = max(0, (int)$limit);
        $this->pruneAstCache();
        return $this;
    }

    public function clearAstCache()
    {
        $this->astCache = array();
        $this->astCacheClock = 0;
        return $this;
    }

    public function moduleNameForFile($file)
    {
        $real = realpath($file);
        if ($real === false) {
            return array('__main__', '');
        }
        foreach ($this->modulePaths as $root) {
            $rootReal = realpath($root);
            if ($rootReal === false || strpos($real, $rootReal . DIRECTORY_SEPARATOR) !== 0) {
                continue;
            }
            $rel = substr($real, strlen($rootReal) + 1);
            $rel = str_replace('\\', '/', $rel);
            if (substr($rel, -12) === '/__init__.py') {
                $pkg = str_replace('/', '.', substr($rel, 0, -12));
                return array($pkg, $pkg);
            }
            if (substr($rel, -3) === '.py') {
                $mod = str_replace('/', '.', substr($rel, 0, -3));
                $dot = strrpos($mod, '.');
                return array($mod, $dot === false ? '' : substr($mod, 0, $dot));
            }
        }
        return array('__main__', '');
    }

    public function run($source)
    {
        $program = $this->compileSource($source, 'source:' . sha1($source), (string)strlen($source));
        return $this->execute($program);
    }

    public function execSourceModule($source, $name = '__main__', $path = null, $package = '', $cacheBeforeExec = true)
    {
        $program = ($path !== null && is_file($path))
            ? $this->compileFile($path, $source)
            : $this->compileSource($source, 'source:' . sha1($source), (string)strlen($source));
        return $this->execCompiledModule($program, $name, $path, $package, $cacheBeforeExec);
    }

    private function execCompiledModule($program, $name = '__main__', $path = null, $package = '', $cacheBeforeExec = true)
    {
        $env = new PHPY_Env($this->globals);
        $env->setGlobalScope(true);
        foreach ($this->globals->exportValues() as $globalName => $globalValue) {
            $env->define($globalName, $globalValue);
        }
        $env->define('__name__', $name);
        $env->define('__package__', $package);
        $module = new PHPY_Module($name, $env, $path);
        if ($cacheBeforeExec) {
            $this->modules[$name] = $module;
        }
        $previous = $this->env;
        $this->env = $env;
        try {
            $this->execute($program);
        } catch (Exception $e) {
            $this->env = $previous;
            throw $e;
        }
        $this->env = $previous;
        if (!$cacheBeforeExec) {
            $this->modules[$name] = $module;
        }
        return $module;
    }

    public function runFileModule($file)
    {
        if (!is_file($file)) {
            throw new PHPY_Error('FileNotFoundError: ' . $file);
        }
        $this->registerEntryRoot($file);
        list($name, $pkg) = $this->moduleNameForFile($file);
        $cacheBeforeExec = substr(str_replace('\\', '/', $file), -11) === '__init__.py';
        return $this->execCompiledModule($this->compileFile($file), $name, $file, $pkg, $cacheBeforeExec);
    }

    private function registerEntryRoot($file)
    {
        $real = realpath($file);
        if ($real === false) {
            return;
        }
        $projectRoot = dirname($this->baseDir);
        if (!is_dir($projectRoot)) {
            return;
        }
        $projectRoot = realpath($projectRoot);
        if ($projectRoot === false) {
            return;
        }
        if (strpos($real, $projectRoot . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }
        $rel = substr($real, strlen($projectRoot) + 1);
        if ($rel === '' || strpos($rel, DIRECTORY_SEPARATOR) === false) {
            $roots = array(dirname($real));
        } else {
            $parts = explode(DIRECTORY_SEPARATOR, $rel);
            $roots = array($projectRoot . DIRECTORY_SEPARATOR . $parts[0]);
        }
        foreach ($roots as $root) {
            if (is_dir($root) && !in_array($root, $this->modulePaths, true)) {
                $this->modulePaths[] = $root;
            }
        }
    }

    private function compileFile($file, $source = null)
    {
        $real = realpath($file);
        if ($real === false) {
            $real = $file;
        }
        $stamp = (string)@filemtime($file) . ':' . (string)@filesize($file);
        $key = 'file:' . $real;
        $cached = $this->getCachedAst($key, $stamp);
        if ($cached !== null) {
            return $cached;
        }
        if ($source === null) {
            $source = file_get_contents($file);
        }
        $program = $this->parseSource($source);
        $this->setCachedAst($key, $stamp, $program);
        return $program;
    }

    private function compileSource($source, $key = null, $stamp = null)
    {
        if ($key !== null) {
            $cached = $this->getCachedAst($key, $stamp);
            if ($cached !== null) {
                return $cached;
            }
        }
        $program = $this->parseSource($source);
        if ($key !== null) {
            $this->setCachedAst($key, $stamp, $program);
        }
        return $program;
    }

    private function compileExpression($source, $key = null, $stamp = null)
    {
        if ($key !== null) {
            $cached = $this->getCachedAst($key, $stamp);
            if ($cached !== null) {
                return $cached;
            }
        }
        $lexer = new PHPY_Lexer($source);
        $parser = new PHPY_Parser($lexer->tokenize());
        $expr = $parser->parseExpressionOnly();
        if ($key !== null) {
            $this->setCachedAst($key, $stamp, $expr);
        }
        return $expr;
    }

    private function parseSource($source)
    {
        $lexer = new PHPY_Lexer($source);
        $parser = new PHPY_Parser($lexer->tokenize());
        return $parser->parse();
    }

    private function getCachedAst($key, $stamp)
    {
        if (!$this->astCacheEnabled || $this->astCacheLimit <= 0 || !isset($this->astCache[$key])) {
            return null;
        }
        if ($this->astCache[$key]['stamp'] !== $stamp) {
            unset($this->astCache[$key]);
            return null;
        }
        $this->astCache[$key]['used'] = ++$this->astCacheClock;
        return $this->astCache[$key]['ast'];
    }

    private function setCachedAst($key, $stamp, $ast)
    {
        if (!$this->astCacheEnabled || $this->astCacheLimit <= 0) {
            return;
        }
        $this->astCache[$key] = array(
            'stamp' => $stamp,
            'ast' => $ast,
            'used' => ++$this->astCacheClock,
        );
        $this->pruneAstCache();
    }

    private function pruneAstCache()
    {
        while ($this->astCacheLimit >= 0 && count($this->astCache) > $this->astCacheLimit) {
            $oldestKey = null;
            $oldestUsed = null;
            foreach ($this->astCache as $key => $entry) {
                if ($oldestUsed === null || $entry['used'] < $oldestUsed) {
                    $oldestKey = $key;
                    $oldestUsed = $entry['used'];
                }
            }
            if ($oldestKey === null) {
                break;
            }
            unset($this->astCache[$oldestKey]);
        }
    }

    public function importModule($name)
    {
        $module = $this->loadModule($name);
        if (!($module instanceof PHPY_Module)) {
            throw new PHPY_Error('ModuleNotFoundError: ' . $name);
        }
        return $module;
    }

    public function define($name, $value)
    {
        $this->globals->define($name, $value);
    }

    public function execBlock($statements, $env)
    {
        if ($env === $this->env) {
            foreach ($statements as $stmt) {
                $this->execute($stmt);
            }
            return null;
        }
        $previous = $this->env;
        $this->env = $env;
        try {
            foreach ($statements as $stmt) {
                $this->execute($stmt);
            }
        } catch (Exception $e) {
            $this->env = $previous;
            throw $e;
        }
        $this->env = $previous;
    }

    public function evalInEnv($expr, $env)
    {
        $previous = $this->env;
        $this->env = $env;
        try {
            $result = $this->evaluate($expr);
        } catch (Exception $e) {
            $this->env = $previous;
            throw $e;
        }
        $this->env = $previous;
        return $result;
    }

    public function makeGenerator($body, $env)
    {
        $previousEnv = $this->env;
        $previousCollector = $this->yieldCollector;
        $stopValue = null;
        $hasStopValue = false;
        $this->env = $env;
        $this->yieldCollector = array();
        try {
            $this->execBlock($body, $env);
        } catch (PHPY_ReturnSignal $ret) {
            $stopValue = $ret->value;
            $hasStopValue = $ret->value !== null;
        } catch (PHPY_Error $e) {
            $this->yieldCollector[] = new PHPY_GeneratorException($e);
        } catch (Exception $e) {
            $items = $this->yieldCollector;
            $this->yieldCollector = $previousCollector;
            $this->env = $previousEnv;
            throw $e;
        }
        $items = $this->yieldCollector;
        $this->yieldCollector = $previousCollector;
        $this->env = $previousEnv;
        return new PHPY_Iterator($items, null, null, $stopValue, $hasStopValue);
    }

    private function emitYield($value)
    {
        if ($this->yieldCollector === null) {
            throw new PHPY_Error('SyntaxError: yield outside function');
        }
        $this->yieldCollector[] = $value;
        return $value;
    }

    private function emitYieldFrom($iterable)
    {
        $iter = $this->toIterator($iterable);
        $returnValue = null;
        while (true) {
            try {
                $this->emitYield($iter->next());
            } catch (PHPY_Error $e) {
                if ($this->isExceptionName($e, 'StopIteration')) {
                    $ev = $this->exceptionValueFromThrowable($e);
                    $returnValue = count($ev->args) > 0 ? $ev->args[0] : null;
                    break;
                }
                throw $e;
            }
        }
        return $returnValue;
    }

    public function evalSourceInCurrentEnv($source)
    {
        $program = $this->compileSource($source, 'source:' . sha1($source), (string)strlen($source));
        return $this->execute($program);
    }

    public function evalSourceInEnv($source, $env)
    {
        $program = $this->compileSource($source, 'source:' . sha1($source), (string)strlen($source));
        $previous = $this->env;
        $this->env = $env;
        try {
            $result = $this->execute($program);
        } catch (Exception $e) {
            $this->env = $previous;
            throw $e;
        }
        $this->env = $previous;
        return $result;
    }

    public function evalExpressionInCurrentEnv($source)
    {
        $source = trim($source);
        return $this->evaluate($this->compileExpression($source, 'expr:' . sha1($source), (string)strlen($source)));
    }

    public function evalExpressionInEnvSource($source, $env)
    {
        $source = trim($source);
        return $this->evalInEnv($this->compileExpression($source, 'expr:' . sha1($source), (string)strlen($source)), $env);
    }

    public function proxyWrap($value)
    {
        if ($value instanceof PHPY_Proxy) {
            return $value;
        }
        if ($this->isProxyValue($value)) {
            return new PHPY_Proxy($this, $value);
        }
        return $this->toPhpValue($value);
    }

    public function proxyValue($value)
    {
        if ($value instanceof PHPY_Proxy) {
            return $value->__phpyValue();
        }
        return $this->fromPhpValue($value);
    }

    public function proxyString($value)
    {
        return $this->format($value);
    }

    public function proxyGet($object, $name)
    {
        $object = $this->proxyValue($object);
        $name = (string)$name;
        if ($object instanceof PHPY_Module) {
            try {
                return $object->env->get($name);
            } catch (PHPY_Error $e) {
                $submodule = $this->loadModule($object->name . '.' . $name);
                if ($submodule instanceof PHPY_Module) {
                    return $submodule;
                }
                throw new PHPY_Error("AttributeError: module '" . $object->name . "' has no attribute '" . $name . "'");
            }
        }
        if ($object instanceof PHPY_Class) {
            if ($name === '__base__') {
                return $object->base;
            }
            if ($name === '__name__') {
                return $object->name;
            }
            if ($name === '__module__') {
                return $object->module;
            }
            $classAttr = $object->lookup($name);
            if ($classAttr instanceof PHPY_StaticMethod) {
                return $classAttr->fn;
            }
            if ($classAttr instanceof PHPY_ClassMethod) {
                return new PHPY_BoundMethod($object, $classAttr->fn);
            }
            return $classAttr;
        }
        if ($object instanceof PHPY_Object || $object instanceof PHPY_File) {
            return $this->callValue($this->globals->get('getattr'), array($object, $name));
        }
        if ($object instanceof PHPY_PhpSymbol) {
            return new PHPY_PhpSymbol($object->name . '\\' . $name);
        }
        if (is_object($object) && !($object instanceof PHPY_NativeCallable)) {
            if (isset($object->{$name})) {
                return $this->fromPhpValue($object->{$name});
            }
            return new PHPY_PhpMember($object, $name);
        }
        $primitiveAttr = $this->primitiveAttribute($object, $name);
        if ($primitiveAttr[0]) {
            return $primitiveAttr[1];
        }
        throw new PHPY_Error("AttributeError: object has no attribute '" . $name . "'");
    }

    public function proxySet($object, $name, $value)
    {
        $object = $this->proxyValue($object);
        $name = (string)$name;
        $runtimeValue = $this->proxyValue($value);
        if ($object instanceof PHPY_Module) {
            $object->env->define($name, $runtimeValue);
            return $runtimeValue;
        }
        if ($object instanceof PHPY_Class) {
            $object->env->define($name, $runtimeValue);
            return $runtimeValue;
        }
        if ($object instanceof PHPY_Object) {
            if ($this->propertySetIfAvailable($object, $name, $runtimeValue)) {
                return $runtimeValue;
            }
            $object->attrs[$name] = $runtimeValue;
            return $runtimeValue;
        }
        if (is_object($object) && !($object instanceof PHPY_NativeCallable)) {
            $object->{$name} = $this->toPhpValue($runtimeValue);
            return $runtimeValue;
        }
        throw new PHPY_Error("AttributeError: can't set attribute '" . $name . "'");
    }

    public function proxyCall($callable, $args)
    {
        $runtimeCallable = $this->proxyValue($callable);
        $runtimeArgs = array();
        foreach ($args as $arg) {
            $runtimeArgs[] = $this->proxyValue($arg);
        }
        return $this->proxyWrap($this->callValue($runtimeCallable, $runtimeArgs));
    }

    private function isProxyValue($value)
    {
        return $value instanceof PHPY_Module
            || $value instanceof PHPY_Class
            || $value instanceof PHPY_Object
            || $value instanceof PHPY_Function
            || $value instanceof PHPY_Lambda
            || $value instanceof PHPY_BoundMethod
            || $value instanceof PHPY_PhpMember
            || $value instanceof PHPY_PhpSymbol;
    }

    private function loadModule($name)
    {
        if (isset($this->modules[$name])) {
            return $this->modules[$name];
        }
        if ($name === 'builtins') {
            $module = new PHPY_Module('builtins', $this->globals, null);
            $this->modules[$name] = $module;
            return $module;
        }
        if (strpos($name, '.') !== false) {
            $parts = explode('.', $name);
            $prefix = '';
            for ($i = 0; $i < count($parts) - 1; $i++) {
                $prefix = $prefix === '' ? $parts[$i] : $prefix . '.' . $parts[$i];
                $this->loadModule($prefix);
            }
        }
        $rel = str_replace('.', DIRECTORY_SEPARATOR, $name);
        $candidates = array();
        foreach ($this->modulePaths as $root) {
            $candidates[] = $root . DIRECTORY_SEPARATOR . $rel . '.py';
            $candidates[] = $root . DIRECTORY_SEPARATOR . $rel . DIRECTORY_SEPARATOR . '__init__.py';
        }
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) {
            return new PHPY_PhpSymbol(str_replace('.', '\\', $name));
        }
        $env = new PHPY_Env($this->globals);
        $env->setGlobalScope(true);
        $env->define('__name__', $name);
        $pkg = '';
        if (substr($path, -11) === '__init__.py') {
            $pkg = $name;
        } elseif (strpos($name, '.') !== false) {
            $pkg = substr($name, 0, strrpos($name, '.'));
        }
        $env->define('__package__', $pkg);
        $module = new PHPY_Module($name, $env, $path);
        $this->modules[$name] = $module;
        $program = $this->compileFile($path);
        $previous = $this->env;
        $this->env = $env;
        try {
            $this->execute($program);
        } catch (Exception $e) {
            $this->env = $previous;
            throw $e;
        }
        $this->env = $previous;
        return $module;
    }

    private function execute($node)
    {
        switch ($node['type']) {
            case 'module':
                return $this->executeModuleNode($node);
            case 'expr':
                return $this->evaluate($node['expr']);
            case 'assign':
                return $this->assign($node['target'], $this->evaluate($node['value']));
            case 'assign_many':
                $value = $this->evaluate($node['value']);
                for ($i = count($node['targets']) - 1; $i >= 0; $i--) {
                    $this->assign($node['targets'][$i], $value);
                }
                return $value;
            case 'annassign':
                if ($node['value'] === null) {
                    return null;
                } else {
                    $value = $this->evaluate($node['value']);
                }
                return $this->assign($node['target'], $value);
            case 'augassign':
                if ($node['target']['type'] === 'index') {
                    $object = $this->evaluate($node['target']['object']);
                    $index = $this->evaluate($node['target']['index']);
                    $old = $this->getIndex($object, $index);
                    $value = $this->applyBinary($node['op'], $old, $this->evaluate($node['value']));
                    $this->setIndex($object, $index, $value);
                    return $value;
                }
                $old = $this->readTarget($node['target']);
                $rhs = $this->evaluate($node['value']);
                if ($old instanceof PHPY_List && !($old instanceof PHPY_Tuple)) {
                    if ($node['op'] === '+' && $rhs instanceof PHPY_List) {
                        $old->items = array_merge($old->items, $rhs->items);
                        return $this->assign($node['target'], $old);
                    }
                    if ($node['op'] === '*' && is_int($rhs)) {
                        $items = array();
                        for ($i = 0; $i < $rhs; $i++) {
                            $items = array_merge($items, $old->items);
                        }
                        $old->items = $items;
                        return $this->assign($node['target'], $old);
                    }
                }
                $value = $this->applyBinary($node['op'], $old, $rhs);
                return $this->assign($node['target'], $value);
            case 'assert':
                if (!$this->truthy($this->evaluate($node['expr']))) {
                    $message = $node['message'] === null ? '' : ': ' . $this->format($this->evaluate($node['message']));
                    throw new PHPY_Error('AssertionError: at line ' . $node['line'] . $message);
                }
                return null;
            case 'del':
                return $this->deleteTarget($node['target']);
            case 'global':
                foreach ($node['names'] as $name) {
                    $this->env->declareGlobal($name);
                }
                return null;
            case 'if':
                return $this->executeIfNode($node);
            case 'while':
                return $this->executeWhileNode($node);
            case 'for':
                return $this->executeForNode($node);
            case 'with':
                return $this->executeWithNode($node);
            case 'function':
                return $this->executeFunctionNode($node);
            case 'class':
                return $this->executeClassNode($node);
            case 'try':
                return $this->executeTryNode($node);
            case 'import':
                return $this->executeImportNode($node);
            case 'raise':
                return $this->executeRaiseNode($node);
            case 'match':
                return $this->executeMatchNode($node);
            case 'return':
                throw new PHPY_ReturnSignal($node['value'] === null ? null : $this->evaluate($node['value']));
            case 'yield':
                return $this->emitYield($node['expr'] === null ? null : $this->evaluate($node['expr']));
            case 'yield_from':
                return $this->emitYieldFrom($this->evaluate($node['expr']));
            case 'break':
                throw new PHPY_BreakSignal();
            case 'continue':
                throw new PHPY_ContinueSignal();
            case 'pass':
                return null;
        }
        throw new PHPY_Error('InternalError: unknown statement ' . $node['type']);
    }

    private function executeModuleNode($node)
    {
        $result = null;
        foreach ($node['body'] as $stmt) {
            $result = $this->execute($stmt);
        }
        return $result;
    }

    private function executeIfNode($node)
    {
        foreach ($node['branches'] as $branch) {
            if ($this->truthy($this->evaluate($branch[0]))) {
                return $this->execBlock($branch[1], $this->env);
            }
        }
        if ($node['else'] !== null) {
            return $this->execBlock($node['else'], $this->env);
        }
        return null;
    }

    private function executeWhileNode($node)
    {
        $broke = false;
        while ($this->truthy($this->evaluate($node['cond']))) {
            try {
                $this->execBlock($node['body'], $this->env);
            } catch (PHPY_ContinueSignal $c) {
                continue;
            } catch (PHPY_BreakSignal $b) {
                $broke = true;
                break;
            }
        }
        if (!$broke && $node['else'] !== null) {
            $this->execBlock($node['else'], $this->env);
        }
        return null;
    }

    private function executeForNode($node)
    {
        $broke = false;
        $iter = $this->toIterator($this->evaluate($node['iter']));
        while (true) {
            try {
                $item = $iter->next();
            } catch (PHPY_Error $e) {
                if ($this->isExceptionName($e, 'StopIteration')) {
                    break;
                }
                throw $e;
            }
            try {
                $this->assign($node['target'], $item);
                $this->execBlock($node['body'], $this->env);
            } catch (PHPY_ContinueSignal $c) {
                continue;
            } catch (PHPY_BreakSignal $b) {
                $broke = true;
                break;
            }
        }
        if (!$broke && $node['else'] !== null) {
            $this->execBlock($node['else'], $this->env);
        }
        return null;
    }

    private function executeWithNode($node)
    {
        $manager = $this->evaluate($node['expr']);
        $entered = $this->callValue($this->memberCallable($manager, '__enter__'), array());
        if ($node['target'] !== null) {
            $this->assign($node['target'], $entered);
        }
        try {
            $result = $this->execBlock($node['body'], $this->env);
        } catch (PHPY_ReturnSignal $s) {
            $this->callValue($this->memberCallable($manager, '__exit__'), array(null, null, null));
            throw $s;
        } catch (PHPY_BreakSignal $s) {
            $this->callValue($this->memberCallable($manager, '__exit__'), array(null, null, null));
            throw $s;
        } catch (PHPY_ContinueSignal $s) {
            $this->callValue($this->memberCallable($manager, '__exit__'), array(null, null, null));
            throw $s;
        } catch (Exception $e) {
            $suppress = $this->callValue($this->memberCallable($manager, '__exit__'), array(null, $this->exceptionValueFromThrowable($e), null));
            if ($this->truthy($suppress)) {
                return null;
            }
            throw $e;
        }
        $this->callValue($this->memberCallable($manager, '__exit__'), array(null, null, null));
        return $result;
    }

    private function executeFunctionNode($node)
    {
        $decorators = array();
        foreach (isset($node['decorators']) ? $node['decorators'] : array() as $decorator) {
            $decorators[] = $this->evaluate($decorator);
        }
        $fn = new PHPY_Function($node['name'], $node['params'], $node['body'], $this->env, $this);
        $fn = $this->applyDecorators($fn, $decorators);
        $this->env->define($node['name'], $fn);
        return $fn;
    }

    private function executeClassNode($node)
    {
        $decorators = array();
        foreach (isset($node['decorators']) ? $node['decorators'] : array() as $decorator) {
            $decorators[] = $this->evaluate($decorator);
        }
        $base = $this->globals->get('object');
        if (!empty($node['bases'])) {
            $baseValue = $this->evaluate($node['bases'][0]);
            if ($baseValue instanceof PHPY_Class) {
                $base = $baseValue;
            }
        }
        $classEnv = new PHPY_Env($this->env);
        $this->execBlock($node['body'], $classEnv);
        try {
            $moduleName = $this->env->get('__name__');
        } catch (PHPY_Error $e) {
            $moduleName = '__main__';
        }
        $cls = new PHPY_Class($node['name'], $classEnv, $base, $moduleName);
        $classEnv->define('__class__', $cls);
        if ($base instanceof PHPY_Class && ($base->name === 'Enum' || $base->isSubclassOfName('Enum'))) {
            $this->initializeEnumMembers($cls);
        }
        $cls = $this->applyDecorators($cls, $decorators);
        $this->env->define($node['name'], $cls);
        return $cls;
    }

    private function executeTryNode($node)
    {
        try {
            $result = $this->execBlock($node['body'], $this->env);
        } catch (PHPY_ReturnSignal $s) {
            if ($node['finally'] !== null) {
                $this->execBlock($node['finally'], $this->env);
            }
            throw $s;
        } catch (PHPY_BreakSignal $s) {
            if ($node['finally'] !== null) {
                $this->execBlock($node['finally'], $this->env);
            }
            throw $s;
        } catch (PHPY_ContinueSignal $s) {
            if ($node['finally'] !== null) {
                $this->execBlock($node['finally'], $this->env);
            }
            throw $s;
        } catch (Exception $e) {
            if (!$node['handlers']) {
                if ($node['finally'] !== null) {
                    $this->execBlock($node['finally'], $this->env);
                }
                throw $e;
            }
            $matched = false;
            foreach ($node['handlers'] as $handler) {
                if ($this->exceptionMatches($e, $handler['expr'])) {
                    $matchedExceptionValue = null;
                    if ($handler['alias'] !== null) {
                        $matchedExceptionValue = $this->exceptionValueFromThrowable($e);
                        $this->env->set($handler['alias'], $matchedExceptionValue);
                    }
                    $previousException = $this->activeException;
                    $this->activeException = $e;
                    try {
                        $result = $this->execBlock($handler['body'], $this->env);
                    } catch (Exception $handlerException) {
                        if ($matchedExceptionValue instanceof PHPY_ExceptionValue && is_array($matchedExceptionValue->args)) {
                            $matchedExceptionValue->args = new PHPY_Tuple($matchedExceptionValue->args);
                        }
                        $this->activeException = $previousException;
                        if ($node['finally'] !== null) {
                            $this->execBlock($node['finally'], $this->env);
                        }
                        throw $handlerException;
                    }
                    if ($matchedExceptionValue instanceof PHPY_ExceptionValue && is_array($matchedExceptionValue->args)) {
                        $matchedExceptionValue->args = new PHPY_Tuple($matchedExceptionValue->args);
                    }
                    $this->activeException = $previousException;
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                if ($node['finally'] !== null) {
                    $this->execBlock($node['finally'], $this->env);
                }
                throw $e;
            }
        }
        if ($node['finally'] !== null) {
            $this->execBlock($node['finally'], $this->env);
        }
        return $result;
    }

    private function executeImportNode($node)
    {
        foreach ($node['names'] as $pair) {
            if ($node['from']) {
                $moduleName = $pair[2];
                $importName = $pair[3];
                $module = $this->loadModule($moduleName);
                if ($module instanceof PHPY_PhpSymbol) {
                    try {
                        $pkg = $this->env->get('__package__');
                    } catch (PHPY_Error $e) {
                        $pkg = '';
                    }
                    if ($pkg !== '') {
                        $bases = array($pkg);
                        $tmp = $pkg;
                        while (strpos($tmp, '.') !== false) {
                            $tmp = substr($tmp, 0, strrpos($tmp, '.'));
                            $bases[] = $tmp;
                        }
                        foreach ($bases as $basePkg) {
                            $relativeName = $moduleName === '' ? $basePkg . '.' . $importName : $basePkg . '.' . $moduleName;
                            $relative = $this->loadModule($relativeName);
                            if (!($relative instanceof PHPY_PhpSymbol)) {
                                $module = $relative;
                                $moduleName = $relativeName;
                                break;
                            }
                        }
                    }
                }
                if ($module instanceof PHPY_Module) {
                    $exports = $module->env->exportValues();
                    if ($importName === '*') {
                        foreach ($exports as $k => $v) {
                            if ($k !== '' && $k[0] !== '_') {
                                $this->env->define($k, $v);
                            }
                        }
                    } elseif (array_key_exists($importName, $exports)) {
                        $this->env->define($pair[0], $exports[$importName]);
                    } elseif ($pair[2] === '' && $pair[0] === $importName) {
                        $this->env->define($pair[0], $module);
                    } else {
                        $submodule = $this->loadModule($moduleName . '.' . $importName);
                        if ($submodule instanceof PHPY_Module) {
                            $this->env->define($pair[0], $submodule);
                        } else {
                            $this->env->define($pair[0], new PHPY_PhpSymbol(str_replace('.', '\\', $pair[1])));
                        }
                    }
                } else {
                    $this->env->define($pair[0], new PHPY_PhpSymbol(str_replace('.', '\\', $pair[1])));
                }
            } else {
                $module = $this->loadModule($pair[1]);
                if ($module instanceof PHPY_PhpSymbol) {
                    throw new PHPY_Error('ImportError: No module named ' . $pair[1]);
                }
                if (strpos($pair[1], '.') !== false && $pair[0] === strtok($pair[1], '.')) {
                    $top = $this->loadModule($pair[0]);
                    $this->env->define($pair[0], $top instanceof PHPY_Module ? $top : $module);
                } else {
                    $this->env->define($pair[0], $module);
                }
            }
        }
        return null;
    }

    private function executeRaiseNode($node)
    {
        if ($node['expr'] === null) {
            if ($this->activeException instanceof Exception) {
                throw $this->activeException;
            }
            throw new PHPY_Error('RuntimeError: No active exception to reraise');
        }
        $value = $this->evaluate($node['expr']);
        if ($value instanceof PHPY_ExceptionValue) {
            throw new PHPY_Error($value->name . ': ' . $this->exceptionMessage($value));
        }
        if ($value instanceof PHPY_Class) {
            throw new PHPY_Error($value->name);
        }
        if (is_string($value) && $this->isExceptionTypeName($value)) {
            throw new PHPY_Error($value);
        }
        throw new PHPY_Error('TypeError: exceptions must derive from BaseException');
    }

    private function executeMatchNode($node)
    {
        $subject = $this->evaluate($node['subject']);
        foreach ($node['cases'] as $case) {
            if ($case['wildcard'] || $this->valueEquals($subject, $this->evaluate($case['pattern']))) {
                return $this->execBlock($case['body'], $this->env);
            }
        }
        return null;
    }

    private function evaluate($node)
    {
        switch ($node['type']) {
            case 'literal':
                return $node['value'];
            case 'fstring':
                return $this->evalFString($node['value']);
            case 'yield_expr':
                return $this->emitYield($node['expr'] === null ? null : $this->evaluate($node['expr']));
            case 'yield_from_expr':
                return $this->emitYieldFrom($this->evaluate($node['expr']));
            case 'name':
                try {
                    return $this->env->get($node['name']);
                } catch (PHPY_Error $e) {
                    if (!$this->isExceptionName($e, 'NameError')) {
                        throw $e;
                    }
                    return new PHPY_PhpSymbol($node['name']);
                }
            case 'list':
            case 'set':
            case 'tuple':
            case 'dict':
            case 'listcomp':
            case 'setcomp':
            case 'dictcomp':
                return $this->evaluateCollectionNode($node);
            case 'unary':
                return $this->evaluateUnaryNode($node);
            case 'binary':
                return $this->evaluateBinaryNode($node);
            case 'compare':
                return $this->evaluateCompareNode($node);
            case 'ifexpr':
                return $this->truthy($this->evaluate($node['cond'])) ? $this->evaluate($node['then']) : $this->evaluate($node['else']);
            case 'walrus':
                $value = $this->evaluate($node['value']);
                $this->env->set($node['name'], $value);
                return $value;
            case 'lambda':
                return new PHPY_Lambda($node['params'], $node['expr'], $this->env, $this);
            case 'call':
                return $this->evaluateCallNode($node);
            case 'index':
            case 'slice':
                return $this->evaluateAccessNode($node);
            case 'member':
                return $this->evaluateMemberNode($node);
        }
        throw new PHPY_Error('InternalError: unknown expression ' . $node['type']);
    }

    private function evaluateCollectionNode($node)
    {
        if ($node['type'] === 'list') {
            $items = array();
            foreach ($node['items'] as $item) {
                $items[] = $this->evaluate($item);
            }
            return new PHPY_List($items);
        }
        if ($node['type'] === 'set') {
            $set = new PHPY_Set();
            foreach ($node['items'] as $item) {
                $this->setAdd($set, $this->evaluate($item));
            }
            return $set;
        }
        if ($node['type'] === 'tuple') {
            $items = array();
            foreach ($node['items'] as $item) {
                $items[] = $this->evaluate($item);
            }
            return new PHPY_Tuple($items);
        }
        if ($node['type'] === 'dict') {
            $items = array();
            foreach ($node['items'] as $pair) {
                $items[$this->key($this->evaluate($pair[0]))] = $this->evaluate($pair[1]);
            }
            return new PHPY_Dict($items);
        }
        if ($node['type'] === 'listcomp') {
            $items = array();
            $items = $this->evalListComprehension($node);
            return new PHPY_List($items);
        }
        if ($node['type'] === 'setcomp') {
            $set = new PHPY_Set();
            $this->evalSetComprehension($node, $set);
            return $set;
        }
        if ($node['type'] === 'dictcomp') {
            $items = $this->evalDictComprehension($node);
            return new PHPY_Dict($items);
        }
        throw new PHPY_Error('InternalError: unknown collection expression ' . $node['type']);
    }

    private function evalListComprehension($node)
    {
        $items = array();
        $this->evalComprehensionCollect($node['clauses'], 0, $node, 'list', $items);
        return $items;
    }

    private function evalSetComprehension($node, $set)
    {
        $this->evalComprehensionCollect($node['clauses'], 0, $node, 'set', $set);
    }

    private function evalDictComprehension($node)
    {
        $items = array();
        $this->evalComprehensionCollect($node['clauses'], 0, $node, 'dict', $items);
        return $items;
    }

    private function evaluateUnaryNode($node)
    {
        $v = $this->evaluate($node['expr']);
        if ($node['op'] === '-') {
            return -$v;
        }
        if ($node['op'] === '+') {
            return +$v;
        }
        if ($node['op'] === 'not') {
            return !$this->truthy($v);
        }
        if ($node['op'] === '~') {
            return ~((int)$v);
        }
        throw new PHPY_Error('InternalError: unknown unary op ' . $node['op']);
    }

    private function evaluateBinaryNode($node)
    {
        if ($node['op'] === 'and') {
            $left = $this->evaluate($node['left']);
            return $this->truthy($left) ? $this->evaluate($node['right']) : $left;
        }
        if ($node['op'] === 'or') {
            $left = $this->evaluate($node['left']);
            return $this->truthy($left) ? $left : $this->evaluate($node['right']);
        }
        return $this->applyBinary($node['op'], $this->evaluate($node['left']), $this->evaluate($node['right']));
    }

    private function evaluateCompareNode($node)
    {
        $left = $this->evaluate($node['left']);
        foreach ($node['ops'] as $op) {
            $right = $this->evaluate($op[1]);
            if (!$this->truthy($this->applyBinary($op[0], $left, $right))) {
                return false;
            }
            $left = $right;
        }
        return true;
    }

    private function evaluateCallNode($node)
    {
        $callee = $this->evaluate($node['callee']);
        $args = array();
        foreach ($node['args'] as $arg) {
            if ($arg['type'] === 'kwarg') {
                $args[] = array('__phpy_kwarg__' => true, 'name' => $arg['name'], 'value' => $this->evaluate($arg['value']));
            } elseif ($arg['type'] === 'stararg') {
                foreach ($this->toPhpArray($this->evaluate($arg['value'])) as $item) {
                    $args[] = $item;
                }
            } elseif ($arg['type'] === 'kwstar') {
                $dict = $this->evaluate($arg['value']);
                foreach ($this->toKeyValuePairs($dict) as $pair) {
                    $args[] = array('__phpy_kwarg__' => true, 'name' => (string)$pair[0], 'value' => $pair[1]);
                }
            } else {
                $args[] = $this->evaluate($arg);
            }
        }
        return $this->callValue($callee, $args);
    }

    private function evaluateAccessNode($node)
    {
        if ($node['type'] === 'index') {
            return $this->getIndex($this->evaluate($node['object']), $this->evaluate($node['index']));
        }
        return $this->getSlice(
            $this->evaluate($node['object']),
            $node['start'] === null ? null : $this->evaluate($node['start']),
            $node['end'] === null ? null : $this->evaluate($node['end']),
            $node['step'] === null ? null : $this->evaluate($node['step'])
        );
    }

    private function evaluateMemberNode($node)
    {
        $object = $this->evaluate($node['object']);
        if ($object instanceof PHPY_Module) {
            try {
                return $object->env->get($node['name']);
            } catch (PHPY_Error $e) {
                $submodule = $this->loadModule($object->name . '.' . $node['name']);
                if ($submodule instanceof PHPY_Module) {
                    return $submodule;
                }
                return new PHPY_PhpSymbol($object->name . '\\' . $node['name']);
            }
        }
        if ($object instanceof PHPY_PhpSymbol) {
            return new PHPY_PhpSymbol($object->name . '\\' . $node['name']);
        }
        $primitiveAttr = $this->primitiveAttribute($object, $node['name']);
        if ($primitiveAttr[0]) {
            return $primitiveAttr[1];
        }
        if ($object instanceof PHPY_MemoryView && $node['name'] === 'nbytes') {
            return strlen($object->data);
        }
        if ($object instanceof PHPY_Complex) {
            if ($node['name'] === 'real') {
                return $object->real;
            }
            if ($node['name'] === 'imag') {
                return $object->imag;
            }
        }
        if ($object instanceof PHPY_Function) {
            if ($node['name'] === '__doc__') {
                return $object->doc;
            }
            if ($node['name'] === '__name__') {
                return $object->getName();
            }
        }
        if ($object instanceof PHPY_EnumMember) {
            if ($node['name'] === 'name') {
                return $object->name;
            }
            if ($node['name'] === 'value') {
                return $object->value;
            }
        }
        if ($object instanceof PHPY_ExceptionValue) {
            if ($node['name'] === 'args') {
                return new PHPY_Tuple($object->args);
            }
            if ($node['name'] === 'value' && $object->name === 'StopIteration') {
                return count($object->args) > 0 ? $object->args[0] : null;
            }
            if ($node['name'] === '__class__') {
                return $object->name;
            }
        }
        if ($object instanceof PHPY_Class) {
            if ($node['name'] === '__base__') {
                return $object->base;
            }
            if ($node['name'] === '__name__') {
                return $object->name;
            }
            if ($node['name'] === '__module__') {
                return $object->module;
            }
            try {
                $classAttr = $object->lookup($node['name']);
                if ($classAttr instanceof PHPY_StaticMethod) {
                    return $classAttr->fn;
                }
                if ($classAttr instanceof PHPY_ClassMethod) {
                    return new PHPY_BoundMethod($object, $classAttr->fn);
                }
                return $classAttr;
            } catch (PHPY_Error $e) {
            }
        }
        if ($object instanceof PHPY_Super) {
            $base = $object->class instanceof PHPY_Class ? $object->class->base : null;
            if ($base instanceof PHPY_Class) {
                $value = $base->lookup($node['name']);
                if ($value instanceof PHPY_Property) {
                    return $this->propertyGet($value, $object->self);
                }
                if ($value instanceof PHPY_StaticMethod) {
                    return $value->fn;
                }
                if ($value instanceof PHPY_ClassMethod) {
                    return new PHPY_BoundMethod($object->self, $value->fn);
                }
                if ($value instanceof PHPY_Function) {
                    return new PHPY_BoundMethod($object->self, $value);
                }
                return $value;
            }
        }
        if ($node['name'] === '__new__' && ($object instanceof PHPY_List || $object instanceof PHPY_Tuple)) {
            return new PHPY_PhpMember($this->globals->get($object instanceof PHPY_Tuple ? 'tuple' : 'list'), '__new__');
        }
        if ($object === $this->globals->get('object')) {
            return new PHPY_PhpMember($object, $node['name']);
        }
        if ((is_object($object) && !($object instanceof PHPY_NativeCallable) && !($object instanceof PHPY_List) && !($object instanceof PHPY_Dict) && !($object instanceof PHPY_Object)) && isset($object->{$node['name']})) {
            return $this->fromPhpValue($object->{$node['name']});
        }
        if ($object instanceof PHPY_Object && $node['name'] === '__dict__') {
            return new PHPY_Dict($object->attrs);
        }
        if ($object instanceof PHPY_Object && $object->classEnv !== null) {
            try {
                $cls = $this->classForObject($object);
                if ($cls instanceof PHPY_Class) {
                    $classAttr = $cls->lookup($node['name']);
                    if ($classAttr instanceof PHPY_Property) {
                        return $this->propertyGet($classAttr, $object);
                    }
                }
            } catch (PHPY_Error $e) {
            }
        }
        if ($object instanceof PHPY_Object && array_key_exists($node['name'], $object->attrs)) {
            return $object->attrs[$node['name']];
        }
        if ($object instanceof PHPY_Object && $object->classEnv !== null) {
            try {
                $cls = $this->classForObject($object);
                if (!($cls instanceof PHPY_Class)) {
                    throw new PHPY_Error('AttributeError');
                }
                $method = $cls->lookup($node['name']);
                if ($method instanceof PHPY_StaticMethod) {
                    return $method->fn;
                }
                if ($method instanceof PHPY_ClassMethod) {
                    return new PHPY_BoundMethod($cls, $method->fn);
                }
                if ($method instanceof PHPY_Function) {
                    return new PHPY_BoundMethod($object, $method);
                }
                return $method;
            } catch (PHPY_Error $e) {
            }
        }
        if ($object instanceof PHPY_Object && $object->classEnv !== null) {
            try {
                return $this->callObjectGetattr($object, $node['name']);
            } catch (PHPY_Error $e) {
                if (!$this->isExceptionName($e, 'AttributeError')) {
                    throw $e;
                }
            }
        }
        if ($object instanceof PHPY_Property && $node['name'] === 'setter') {
            return new PHPY_NativeCallable($this, 'nativePropertySetter', $object);
        }
        return new PHPY_PhpMember($object, $node['name']);
    }

    private function assign($target, $value)
    {
        if ($target['type'] === 'name') {
            return $this->env->set($target['name'], $value);
        }
        if ($target['type'] === 'list' || $target['type'] === 'tuple') {
            $values = $this->toPhpArray($value);
            $starIndex = -1;
            foreach ($target['items'] as $i => $itemTarget) {
                if ($itemTarget['type'] === 'star') {
                    $starIndex = $i;
                    break;
                }
            }
            if ($starIndex >= 0) {
                $before = $starIndex;
                $after = count($target['items']) - $starIndex - 1;
                if (count($values) < $before + $after) {
                    throw new PHPY_Error('ValueError: not enough values to unpack');
                }
                for ($i = 0; $i < $before; $i++) {
                    $this->assign($target['items'][$i], $values[$i]);
                }
                $rest = array_slice($values, $before, count($values) - $before - $after);
                $this->assign($target['items'][$starIndex]['value'], new PHPY_List($rest));
                $this->syncClassTupleAssignmentTarget($target['items'][$starIndex]['value']);
                for ($i = 0; $i < $after; $i++) {
                    $this->assign($target['items'][$starIndex + 1 + $i], $values[count($values) - $after + $i]);
                    $this->syncClassTupleAssignmentTarget($target['items'][$starIndex + 1 + $i]);
                }
                return $value;
            }
            if (count($values) !== count($target['items'])) {
                throw new PHPY_Error('ValueError: unpack mismatch');
            }
            foreach ($target['items'] as $i => $itemTarget) {
                $this->assign($itemTarget, $values[$i]);
                $this->syncClassTupleAssignmentTarget($itemTarget);
            }
            return $value;
        }
        if ($target['type'] === 'index') {
            $object = $this->evaluate($target['object']);
            $index = $this->evaluate($target['index']);
            $this->setIndex($object, $index, $value);
            return $value;
        }
        if ($target['type'] === 'member') {
            $object = $this->evaluate($target['object']);
            $name = $target['name'];
            if ($object instanceof PHPY_Module) {
                $object->env->define($name, $value);
                return $value;
            }
            if ($object instanceof PHPY_Class) {
                $object->env->define($name, $value);
                return $value;
            }
            if ($object instanceof PHPY_Object) {
                if ($this->propertySetIfAvailable($object, $name, $value)) {
                    return $value;
                }
                $object->attrs[$name] = $value;
                return $value;
            }
            if (is_object($object)) {
                $object->{$name} = $this->toPhpValue($value);
                return $value;
            }
        }
        throw new PHPY_Error('SyntaxError: invalid assignment target');
    }

    private function syncClassTupleAssignmentTarget($target)
    {
        if ($target['type'] === 'name' && $this->env instanceof PHPY_Env) {
            $this->env->define($target['name'], $this->env->get($target['name']));
        }
    }

    private function deleteTarget($target)
    {
        if ($target['type'] === 'name') {
            $this->env->delete($target['name']);
            return null;
        }
        if ($target['type'] === 'index') {
            $object = $this->evaluate($target['object']);
            $index = $this->evaluate($target['index']);
            if ($object instanceof PHPY_List && !($object instanceof PHPY_Tuple)) {
                $i = (int)$index;
                if ($i < 0) {
                    $i = count($object->items) + $i;
                }
                array_splice($object->items, $i, 1);
                return null;
            }
            if ($object instanceof PHPY_Dict) {
                unset($object->items[$this->key($index)]);
                return null;
            }
        }
        if ($target['type'] === 'slice') {
            $object = $this->evaluate($target['object']);
            if ($object instanceof PHPY_List && !($object instanceof PHPY_Tuple)) {
                $n = count($object->items);
                $start = $target['start'] === null ? 0 : (int)$this->evaluate($target['start']);
                $end = $target['end'] === null ? $n : (int)$this->evaluate($target['end']);
                if ($start < 0) {
                    $start = $n + $start;
                }
                if ($end < 0) {
                    $end = $n + $end;
                }
                $start = max(0, min($n, $start));
                $end = max(0, min($n, $end));
                if ($end > $start) {
                    array_splice($object->items, $start, $end - $start);
                }
                return null;
            }
        }
        throw new PHPY_Error('TypeError: cannot delete target');
    }

    private function evalComprehension($clauses, $index, $emit)
    {
        if ($index >= count($clauses)) {
            PHPY_Runtime::callNative($emit, array());
            return;
        }
        $clause = $clauses[$index];
        foreach ($this->toIterable($this->evaluate($clause['iter'])) as $item) {
            $this->assign($clause['target'], $item);
            $ok = true;
            foreach ($clause['ifs'] as $cond) {
                if (!$this->truthy($this->evaluate($cond))) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $this->evalComprehension($clauses, $index + 1, $emit);
            }
        }
    }

    private function evalComprehensionCollect($clauses, $index, $node, $kind, &$out)
    {
        if ($index >= count($clauses)) {
            if ($kind === 'list') {
                $out[] = $this->evaluate($node['expr']);
            } elseif ($kind === 'set') {
                $this->setAdd($out, $this->evaluate($node['expr']));
            } else {
                $out[$this->key($this->evaluate($node['key']))] = $this->evaluate($node['value']);
            }
            return;
        }
        $clause = $clauses[$index];
        foreach ($this->toIterable($this->evaluate($clause['iter'])) as $item) {
            $this->assign($clause['target'], $item);
            $ok = true;
            foreach ($clause['ifs'] as $cond) {
                if (!$this->truthy($this->evaluate($cond))) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $this->evalComprehensionCollect($clauses, $index + 1, $node, $kind, $out);
            }
        }
    }

    private function evalFString($text)
    {
        $out = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '{' && $i + 1 < $len && $text[$i + 1] === '{') {
                $out .= '{';
                $i++;
                continue;
            }
            if ($ch === '}' && $i + 1 < $len && $text[$i + 1] === '}') {
                $out .= '}';
                $i++;
                continue;
            }
            if ($ch !== '{') {
                $out .= $ch;
                continue;
            }
            $end = $this->findFStringFieldEnd($text, $i + 1);
            $field = substr($text, $i + 1, $end - $i - 1);
            list($expr, $conversion, $format) = $this->splitFStringField($field);
            $value = $this->evalExpressionSource(trim($expr));
            $s = $conversion === 'r' ? $this->repr($value) : $this->format($value);
            $out .= $format === null ? $s : $this->applyMiniFormat($value, $format, $s);
            $i = $end;
        }
        return $out;
    }

    private function findFStringFieldEnd($text, $start)
    {
        $len = strlen($text);
        $depth = 0;
        for ($i = $start; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                while ($i < $len) {
                    if ($text[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($text[$i] === $quote) {
                        break;
                    }
                    $i++;
                }
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
                continue;
            }
            if ($ch === ')' || $ch === ']') {
                $depth--;
                continue;
            }
            if ($ch === '}') {
                if ($depth === 0) {
                    return $i;
                }
                $depth--;
            }
        }
        throw new PHPY_Error('SyntaxError: unterminated f-string expression');
    }

    private function splitFStringField($field)
    {
        $conversion = null;
        $format = null;
        $split = $this->findTopLevelFieldSeparator($field, ':');
        if ($split !== null) {
            $format = substr($field, $split + 1);
            $field = substr($field, 0, $split);
        }
        $bang = $this->findTopLevelFieldSeparator($field, '!');
        if ($bang !== null) {
            $conversion = substr($field, $bang + 1);
            $field = substr($field, 0, $bang);
        }
        return array($field, $conversion, $format);
    }

    private function findTopLevelFieldSeparator($text, $separator)
    {
        $depth = 0;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                while ($i < $len) {
                    if ($text[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($text[$i] === $quote) {
                        break;
                    }
                    $i++;
                }
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']' || $ch === '}') {
                $depth--;
            } elseif ($ch === $separator && $depth === 0) {
                return $i;
            }
        }
        return null;
    }

    private function evalExpressionSource($source)
    {
        return $this->evaluate($this->compileExpression($source, 'expr:' . sha1($source), (string)strlen($source)));
    }

    private function applyMiniFormat($value, $format, $textValue = null)
    {
        return $this->valueFormatter->applyMiniFormat($value, $format, $textValue);
    }

    public function nativePropertySetter($args, $prop)
    {
        return new PHPY_Property($prop->fget, isset($args[0]) ? $args[0] : null);
    }

    public function nativeIntAdd($args, $context = null)
    {
        return (isset($args[0]) ? $args[0] : 0) + (isset($args[1]) ? $args[1] : 0);
    }

    public function nativeBoundIntAdd($args, $object)
    {
        return $object + (isset($args[0]) ? $args[0] : 0);
    }

    public function nativeMapNext($args, $context)
    {
        return $this->callValue($context['fn'], array($context['iter']->next()));
    }

    public function compareSortItems($a, $b)
    {
        if ($this->sortKeyCallable !== null) {
            $a = $this->callValue($this->sortKeyCallable, array($a));
            $b = $this->callValue($this->sortKeyCallable, array($b));
        }
        if ($a == $b) {
            return 0;
        }
        return $a < $b ? -1 : 1;
    }

    private function readTarget($target)
    {
        if ($target['type'] === 'name') {
            return $this->env->get($target['name']);
        }
        if ($target['type'] === 'index') {
            return $this->getIndex($this->evaluate($target['object']), $this->evaluate($target['index']));
        }
        if ($target['type'] === 'member') {
            return $this->evaluate($target);
        }
        throw new PHPY_Error('SyntaxError: invalid assignment target');
    }

    private function applyBinary($op, $a, $b)
    {
        if ($a instanceof PHPY_PhpSymbol || $b instanceof PHPY_PhpSymbol) {
            $sym = $a instanceof PHPY_PhpSymbol ? $a : $b;
            throw new PHPY_Error("NameError: name '" . $sym->name . "' is not defined");
        }
        if (($a instanceof PHPY_Set || $b instanceof PHPY_Set) && in_array($op, array('|', '&', '^', '-'), true)) {
            return $this->setBinary($op, $a, $b);
        }
        $dunder = $this->binaryDunder($op, $a, $b);
        if ($dunder[0]) {
            return $dunder[1];
        }
        switch ($op) {
            case '+':
                if ($a instanceof PHPY_Bytes && $b instanceof PHPY_Bytes) {
                    return ($a instanceof PHPY_ByteArray) ? new PHPY_ByteArray($a->data . $b->data) : new PHPY_Bytes($a->data . $b->data);
                }
                if ($a instanceof PHPY_List && $b instanceof PHPY_List) {
                    $items = array_merge($a->items, $b->items);
                    return ($a instanceof PHPY_Tuple && $b instanceof PHPY_Tuple) ? new PHPY_Tuple($items) : new PHPY_List($items);
                }
                if (is_string($a) || is_string($b)) {
                    return (string)$a . (string)$b;
                }
                return $a + $b;
            case '-': return $a - $b;
            case '*':
                if ($a instanceof PHPY_Bytes && is_int($b)) {
                    $data = str_repeat($a->data, $b);
                    return ($a instanceof PHPY_ByteArray) ? new PHPY_ByteArray($data) : new PHPY_Bytes($data);
                }
                if (is_int($a) && $b instanceof PHPY_Bytes) {
                    $data = str_repeat($b->data, $a);
                    return ($b instanceof PHPY_ByteArray) ? new PHPY_ByteArray($data) : new PHPY_Bytes($data);
                }
                if (is_int($a) && $b instanceof PHPY_List) {
                    $items = array();
                    for ($i = 0; $i < $a; $i++) {
                        $items = array_merge($items, $b->items);
                    }
                    return ($b instanceof PHPY_Tuple) ? new PHPY_Tuple($items) : new PHPY_List($items);
                }
                if (is_string($a) && is_int($b)) {
                    return str_repeat($a, $b);
                }
                if (is_int($a) && is_string($b)) {
                    return str_repeat($b, $a);
                }
                if ($a instanceof PHPY_List && is_int($b)) {
                    $items = array();
                    for ($i = 0; $i < $b; $i++) {
                        $items = array_merge($items, $a->items);
                    }
                    return ($a instanceof PHPY_Tuple) ? new PHPY_Tuple($items) : new PHPY_List($items);
                }
                return $a * $b;
            case '/':
                if ($b == 0) {
                    throw new PHPY_Error('ZeroDivisionError: division by zero');
                }
                return $a / $b;
            case '//':
                if ($b == 0) {
                    throw new PHPY_Error('ZeroDivisionError: integer division or modulo by zero');
                }
                $q = floor($a / $b);
                return (is_float($a) || is_float($b)) ? $q : (int)$q;
            case '%':
                if (is_string($a)) {
                    return $this->oldStyleFormat($a, $b);
                }
                if ($b == 0) {
                    throw new PHPY_Error('ZeroDivisionError: integer division or modulo by zero');
                }
                $q = floor($a / $b);
                $r = $a - $q * $b;
                return (is_float($a) || is_float($b)) ? $r : (int)$r;
            case '**': return pow($a, $b);
            case '<<': return ((int)$a) << ((int)$b);
            case '>>': return ((int)$a) >> ((int)$b);
            case '&': return is_bool($a) && is_bool($b) ? ($a && $b) : (((int)$a) & ((int)$b));
            case '|': return is_bool($a) && is_bool($b) ? ($a || $b) : (((int)$a) | ((int)$b));
            case '^': return is_bool($a) && is_bool($b) ? ($a xor $b) : (((int)$a) ^ ((int)$b));
            case '==': return $this->valueEquals($a, $b);
            case '!=': return !$this->valueEquals($a, $b);
            case '<': return $this->richCompare($a, $b, '__lt__', 'lt');
            case '>': return $this->richCompare($a, $b, '__gt__', 'gt');
            case '<=': return $this->richCompare($a, $b, '__le__', 'le');
            case '>=': return $this->richCompare($a, $b, '__ge__', 'ge');
            case 'in': return $this->contains($b, $a);
            case 'not in': return !$this->contains($b, $a);
            case 'is': return $a === $b;
            case 'is not': return $a !== $b;
        }
        throw new PHPY_Error('TypeError: unsupported operator ' . $op);
    }

    private function binaryDunder($op, $a, $b)
    {
        $methods = array(
            '+' => array('__add__', '__radd__'),
            '-' => array('__sub__', '__rsub__'),
            '*' => array('__mul__', '__rmul__'),
            '/' => array('__truediv__', '__rtruediv__'),
            '//' => array('__floordiv__', '__rfloordiv__'),
            '%' => array('__mod__', '__rmod__'),
            '**' => array('__pow__', '__rpow__'),
        );
        if (!isset($methods[$op])) {
            return array(false, null);
        }
        $left = $this->callBinaryDunder($a, $methods[$op][0], $b);
        if ($left[0]) {
            return $left;
        }
        return $this->callBinaryDunder($b, $methods[$op][1], $a);
    }

    private function callBinaryDunder($object, $methodName, $other)
    {
        if ($object instanceof PHPY_Object && $object->classRef instanceof PHPY_Class) {
            try {
                $method = $object->classRef->lookup($methodName);
                if ($method instanceof PHPY_Function) {
                    $bound = new PHPY_BoundMethod($object, $method);
                    $result = $bound->call(array($other));
                    if ($result !== PHPY_Sentinel::notImplemented()) {
                        return array(true, $result);
                    }
                }
            } catch (PHPY_Error $e) {
            }
        }
        return array(false, null);
    }

    private function callValue($callee, $args)
    {
        if ($callee instanceof PHPY_Function) {
            return $callee->call($args);
        }
        if ($callee instanceof PHPY_Lambda) {
            return $callee->call($args);
        }
        if ($callee instanceof PHPY_BoundMethod) {
            return $callee->call($args);
        }
        if ($callee instanceof PHPY_Class) {
            return $callee->call($args);
        }
        if ($callee instanceof PHPY_Object && $callee->classEnv !== null) {
            try {
                $cls = $this->classForObject($callee);
                $method = $cls instanceof PHPY_Class ? $cls->lookup('__call__') : null;
                if ($method instanceof PHPY_Function) {
                    $bound = new PHPY_BoundMethod($callee, $method);
                    return $bound->call($args);
                }
            } catch (PHPY_Error $e) {
            }
        }
        if (is_string($callee) && $this->isExceptionTypeName($callee)) {
            return new PHPY_ExceptionValue($callee, $args);
        }
        if ($callee instanceof PHPY_PhpSymbol) {
            return $this->callPhpSymbol($callee->name, $args);
        }
        if ($callee instanceof PHPY_NativeCallable) {
            return $callee->call($args);
        }
        if (is_callable($callee)) {
            return call_user_func($callee, $args);
        }
        if ($callee instanceof PHPY_PhpMember) {
            return $this->callMember($callee->object, $callee->name, $args);
        }
        throw new PHPY_Error('TypeError: object is not callable');
    }

    private function memberCallable($object, $name)
    {
        if ($object instanceof PHPY_Object && $object->classRef instanceof PHPY_Class) {
            $method = $object->classRef->lookup($name);
            if ($method instanceof PHPY_Function) {
                return new PHPY_BoundMethod($object, $method);
            }
        }
        if ($object instanceof PHPY_File) {
            return new PHPY_PhpMember($object, $name);
        }
        throw new PHPY_Error("AttributeError: object has no method '" . $name . "'");
    }

    private function applyDecorators($value, $decorators)
    {
        for ($i = count($decorators) - 1; $i >= 0; $i--) {
            $value = $this->callValue($decorators[$i], array($value));
        }
        return $value;
    }

    private function propertyGet($prop, $object)
    {
        if (!($prop->fget instanceof PHPY_Function) && !($prop->fget instanceof PHPY_BoundMethod) && !($prop->fget instanceof PHPY_Lambda) && !is_callable($prop->fget)) {
            throw new PHPY_Error('AttributeError: unreadable attribute');
        }
        return $this->callValue($prop->fget, array($object));
    }

    private function propertySetIfAvailable($object, $name, $value)
    {
        try {
            $cls = $this->classForObject($object);
            if (!($cls instanceof PHPY_Class)) {
                return false;
            }
            $classAttr = $cls->lookup($name);
        } catch (PHPY_Error $e) {
            return false;
        }
        if (!($classAttr instanceof PHPY_Property)) {
            return false;
        }
        if ($classAttr->fset === null) {
            throw new PHPY_Error("AttributeError: can't set attribute");
        }
        $this->callValue($classAttr->fset, array($object, $value));
        return true;
    }

    private function initializeEnumMembers($cls)
    {
        foreach ($cls->env->exportValues() as $name => $value) {
            if ($name === '__class__' || $name === '__module__' || $name === '__base__' || strpos($name, '__') === 0) {
                continue;
            }
            if ($value instanceof PHPY_Function || $value instanceof PHPY_StaticMethod || $value instanceof PHPY_ClassMethod || $value instanceof PHPY_Property) {
                continue;
            }
            $cls->env->define($name, new PHPY_EnumMember($cls->name, $name, $value));
        }
    }

    private function primitiveAttribute($object, $name)
    {
        if ($object === $this->globals->get('object') && $name === '__base__') {
            return array(true, null);
        }
        if ($object === $this->globals->get('int') && $name === '__add__') {
            return array(true, new PHPY_NativeCallable($this, 'nativeIntAdd'));
        }
        if (is_int($object) && $name === '__add__') {
            return array(true, new PHPY_NativeCallable($this, 'nativeBoundIntAdd', $object));
        }
        return array(false, null);
    }

    private function callObjectGetattr($object, $name)
    {
        $cls = $this->classForObject($object);
        if (!($cls instanceof PHPY_Class)) {
            throw new PHPY_Error('AttributeError');
        }
        $method = $cls->lookup('__getattr__');
        if (!($method instanceof PHPY_Function)) {
            throw new PHPY_Error('AttributeError');
        }
        $bound = new PHPY_BoundMethod($object, $method);
        return $bound->call(array($name));
    }

    private function hashValue($value)
    {
        if ($value instanceof PHPY_Dict || ($value instanceof PHPY_Set && !($value instanceof PHPY_FrozenSet)) || ($value instanceof PHPY_List && !($value instanceof PHPY_Tuple))) {
            throw new PHPY_Error("TypeError: unhashable type");
        }
        if ($value instanceof PHPY_Object && $value->classEnv !== null) {
            $cls = $this->classForObject($value);
            $hasEq = false;
            $hasHash = false;
            try {
                $cls->lookup('__eq__');
                $hasEq = true;
            } catch (PHPY_Error $e) {
            }
            try {
                $cls->lookup('__hash__');
                $hasHash = true;
            } catch (PHPY_Error $e) {
            }
            if ($hasEq && !$hasHash) {
                throw new PHPY_Error("TypeError: unhashable type");
            }
            return PHPY_Runtime::objectId($value);
        }
        if ($value instanceof PHPY_Tuple) {
            $hash = 0x345678;
            foreach ($value->items as $item) {
                $hash = (($hash * 1000003) ^ $this->hashValue($item)) & 0x7fffffff;
            }
            return $hash;
        }
        if ($value instanceof PHPY_FrozenSet) {
            $hash = 1927868237;
            foreach ($value->items as $item) {
                $hash ^= $this->hashValue($item) + 0x9e3779b9 + (($hash << 6) & 0x7fffffff) + ($hash >> 2);
                $hash &= 0x7fffffff;
            }
            return $hash;
        }
        if ($value instanceof PHPY_Bytes) {
            return crc32($value->data);
        }
        if (is_string($value)) {
            return crc32($value);
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return crc32((string)$value);
        }
        if ($value === null) {
            return 0;
        }
        if (is_object($value)) {
            return PHPY_Runtime::objectId($value);
        }
        return crc32((string)$value);
    }

    private function oldStyleFormat($format, $value)
    {
        return $this->valueFormatter->oldStyleFormat($format, $value);
    }

    private function compareFallback($fallback, $a, $b)
    {
        if ($fallback === 'lt') {
            return $a < $b;
        }
        if ($fallback === 'gt') {
            return $a > $b;
        }
        if ($fallback === 'le') {
            return $a <= $b;
        }
        if ($fallback === 'ge') {
            return $a >= $b;
        }
        return false;
    }

    private function callMember($object, $name, $args)
    {
        if ($object instanceof PHPY_File) {
            if ($name === '__enter__') {
                return $object;
            }
            if ($name === '__exit__' || $name === 'close') {
                if (is_resource($object->handle)) {
                    fclose($object->handle);
                }
                return null;
            }
            if ($name === 'write') {
                $value = isset($args[0]) ? $args[0] : '';
                $data = $value instanceof PHPY_Bytes ? $value->data : (string)$value;
                return fwrite($object->handle, $data);
            }
            if ($name === 'read') {
                $size = isset($args[0]) ? (int)$args[0] : -1;
                $data = $size < 0 ? PHPY_Runtime::streamGetContents($object->handle) : fread($object->handle, $size);
                return $object->binary ? new PHPY_Bytes($data) : $data;
            }
            if ($name === 'tell') {
                return ftell($object->handle);
            }
            if ($name === 'seek') {
                $offset = isset($args[0]) ? (int)$args[0] : 0;
                $whence = isset($args[1]) ? (int)$args[1] : SEEK_SET;
                fseek($object->handle, $offset, $whence);
                return null;
            }
        }
        if ($object === $this->globals->get('object') && $name === '__new__') {
            $obj = new PHPY_Object();
            if (isset($args[0]) && $args[0] instanceof PHPY_Class) {
                $obj->classRef = $args[0];
                $obj->classEnv = $args[0]->env;
            }
            return $obj;
        }
        if ($name === '__new__') {
            if ($object === $this->globals->get('list')) {
                return new PHPY_List();
            }
            if ($object === $this->globals->get('tuple')) {
                return new PHPY_Tuple();
            }
            if ($object === $this->globals->get('dict')) {
                return new PHPY_Dict();
            }
        }
        if ($object instanceof PHPY_PhpSymbol) {
            return $this->callPhpSymbol($object->name . '::' . $name, $args);
        }
        if (is_object($object) && !($object instanceof PHPY_NativeCallable) && !($object instanceof PHPY_List) && !($object instanceof PHPY_Dict) && !($object instanceof PHPY_Object)) {
            if (method_exists($object, $name)) {
                return $this->fromPhpValue(call_user_func_array(array($object, $name), $this->phpArgs($args)));
            }
            if (isset($object->{$name})) {
                return $this->fromPhpValue($object->{$name});
            }
        }
        if ($object instanceof PHPY_Set) {
            if ($name === 'add') {
                $this->setAdd($object, isset($args[0]) ? $args[0] : null);
                return null;
            }
            if ($name === 'remove') {
                $key = $this->key(isset($args[0]) ? $args[0] : null);
                if (!array_key_exists($key, $object->items)) {
                    throw new PHPY_Error('KeyError: ' . $key);
                }
                unset($object->items[$key]);
                return null;
            }
            if ($name === 'discard') {
                unset($object->items[$this->key(isset($args[0]) ? $args[0] : null)]);
                return null;
            }
            if ($name === 'clear') {
                $object->items = array();
                return null;
            }
            if ($name === 'copy') {
                return new PHPY_Set($object->items);
            }
            if ($name === 'update') {
                $other = $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set());
                $object->items = $this->setBinary('|', $object, $other)->items;
                return null;
            }
            if ($name === 'union') {
                return $this->setBinary('|', $object, $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set()));
            }
            if ($name === 'intersection') {
                return $this->setBinary('&', $object, $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set()));
            }
            if ($name === 'difference') {
                return $this->setBinary('-', $object, $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set()));
            }
            if ($name === 'symmetric_difference') {
                return $this->setBinary('^', $object, $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set()));
            }
            if ($name === 'issubset') {
                $other = $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set());
                foreach ($object->items as $k => $v) {
                    if (!array_key_exists($k, $other->items)) return false;
                }
                return true;
            }
            if ($name === 'issuperset') {
                $other = $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set());
                foreach ($other->items as $k => $v) {
                    if (!array_key_exists($k, $object->items)) return false;
                }
                return true;
            }
            if ($name === 'isdisjoint') {
                $other = $this->setFromIterable(isset($args[0]) ? $args[0] : new PHPY_Set());
                foreach ($object->items as $k => $v) {
                    if (array_key_exists($k, $other->items)) return false;
                }
                return true;
            }
        }
        if ($object instanceof PHPY_List) {
            if ($name === '__getitem__') {
                return $this->getIndex($object, isset($args[0]) ? $args[0] : 0);
            }
            if ($name === 'append') {
                $object->items[] = isset($args[0]) ? $args[0] : null;
                return null;
            }
            if ($name === 'count') {
                $n = 0;
                foreach ($object->items as $item) {
                    if ($this->valueEquals($item, isset($args[0]) ? $args[0] : null)) {
                        $n++;
                    }
                }
                return $n;
            }
            if ($name === 'remove') {
                foreach ($object->items as $i => $item) {
                    if ($this->valueEquals($item, isset($args[0]) ? $args[0] : null)) {
                        array_splice($object->items, $i, 1);
                        return null;
                    }
                }
                throw new PHPY_Error('ValueError: list.remove(x): x not in list');
            }
            if ($name === 'extend') {
                $object->items = array_merge($object->items, $this->toIterable(isset($args[0]) ? $args[0] : new PHPY_List()));
                return null;
            }
            if ($name === 'insert') {
                $i = isset($args[0]) ? (int)$args[0] : 0;
                $v = isset($args[1]) ? $args[1] : null;
                array_splice($object->items, $i, 0, array($v));
                return null;
            }
            if ($name === 'clear') {
                $object->items = array();
                return null;
            }
            if ($name === 'copy') {
                return ($object instanceof PHPY_Tuple) ? new PHPY_Tuple($object->items) : new PHPY_List($object->items);
            }
            if ($name === 'index') {
                $start = isset($args[1]) ? (int)$args[1] : 0;
                if ($start < 0) {
                    $start = count($object->items) + $start;
                }
                for ($i = max(0, $start); $i < count($object->items); $i++) {
                    if ($this->valueEquals($object->items[$i], isset($args[0]) ? $args[0] : null)) {
                        return $i;
                    }
                }
                throw new PHPY_Error('ValueError: list.index(x): x not in list');
            }
            if ($name === 'pop') {
                if (count($args) > 1) {
                    throw new PHPY_Error('TypeError: pop expected at most 1 argument');
                }
                if (isset($args[0])) {
                    $i = (int)$args[0];
                    if ($i < 0) {
                        $i = count($object->items) + $i;
                    }
                    if ($i < 0 || $i >= count($object->items)) {
                        throw new PHPY_Error('IndexError: pop index out of range');
                    }
                    $v = $object->items[$i];
                    array_splice($object->items, $i, 1);
                    return $v;
                }
                return array_pop($object->items);
            }
            if ($name === 'reverse') {
                $object->items = array_reverse($object->items);
                return null;
            }
            if ($name === 'sort') {
                $reverse = false;
                $key = null;
                foreach ($args as $arg) {
                    if (is_array($arg) && isset($arg['__phpy_kwarg__']) && $arg['name'] === 'reverse') {
                        $reverse = $this->truthy($arg['value']);
                    } elseif (is_array($arg) && isset($arg['__phpy_kwarg__']) && $arg['name'] === 'key') {
                $key = $arg['value'];
                    }
                }
                if ($key !== null) {
                    $oldSortKey = $this->sortKeyCallable;
                    $this->sortKeyCallable = $key;
                    usort($object->items, array($this, 'compareSortItems'));
                    $this->sortKeyCallable = $oldSortKey;
                } else {
                    sort($object->items);
                }
                if ($reverse) {
                    $object->items = array_reverse($object->items);
                }
                return null;
            }
        }
        if ($object instanceof PHPY_Dict) {
            if ($name === 'clear') {
                $object->items = array();
                return null;
            }
            if ($name === 'copy') {
                return new PHPY_Dict($object->items);
            }
            if ($name === 'update') {
                $other = isset($args[0]) ? $args[0] : new PHPY_Dict();
                foreach ($this->toKeyValuePairs($other) as $pair) {
                    $object->items[$this->key($pair[0])] = $pair[1];
                }
                return null;
            }
            if ($name === 'pop') {
                $key = $this->key(isset($args[0]) ? $args[0] : null);
                if (array_key_exists($key, $object->items)) {
                    $v = $object->items[$key];
                    unset($object->items[$key]);
                    return $v;
                }
                if (array_key_exists(1, $args)) {
                    return $args[1];
                }
                throw new PHPY_Error('KeyError: ' . $key);
            }
            if ($name === 'popitem') {
                if (!$object->items) {
                    throw new PHPY_Error('KeyError: popitem(): dictionary is empty');
                }
                end($object->items);
                $key = key($object->items);
                $value = array_pop($object->items);
                return new PHPY_Tuple(array((string)$key, $value));
            }
            if ($name === 'keys') {
                return new PHPY_List(array_keys($object->items));
            }
            if ($name === 'values') {
                return new PHPY_List(array_values($object->items));
            }
            if ($name === 'items') {
                $pairs = array();
                foreach ($object->items as $k => $v) {
                    $pairs[] = new PHPY_Tuple(array($k, $v));
                }
                return new PHPY_List($pairs);
            }
            if ($name === 'get') {
                if (count($args) > 2) {
                    throw new PHPY_Error('TypeError: get expected at most 2 arguments');
                }
                $key = isset($args[0]) ? $this->key($args[0]) : '';
                return array_key_exists($key, $object->items) ? $object->items[$key] : (isset($args[1]) ? $args[1] : null);
            }
        }
        if (is_int($object) || is_float($object)) {
            if ($name === 'bit_length') {
                $n = abs($object);
                $bits = 0;
                while ($n > 0) {
                    $bits++;
                    $n = floor($n / 2);
                }
                return $bits;
            }
        }
        if (is_string($object)) {
            if ($name === 'upper') {
                return strtoupper($object);
            }
            if ($name === 'lower') {
                return strtolower($object);
            }
            if ($name === 'strip') {
                return isset($args[0]) ? trim($object, $args[0]) : trim($object);
            }
            if ($name === 'lstrip') {
                return isset($args[0]) ? ltrim($object, $args[0]) : ltrim($object);
            }
            if ($name === 'rstrip') {
                return isset($args[0]) ? rtrim($object, $args[0]) : rtrim($object);
            }
            if ($name === 'split') {
                if (!isset($args[0])) {
                    $parts = preg_split('/\s+/', trim($object));
                    return new PHPY_List($parts === false || $parts === array('') ? array() : $parts);
                }
                if ($args[0] === '') {
                    throw new PHPY_Error('ValueError: empty separator');
                }
                return new PHPY_List(explode($args[0], $object));
            }
            if ($name === 'join') {
                $items = isset($args[0]) ? $this->toIterable($args[0]) : array();
                $parts = array();
                foreach ($items as $item) {
                    $parts[] = $this->format($item);
                }
                return implode($object, $parts);
            }
            if ($name === 'replace') {
                return str_replace(isset($args[0]) ? $args[0] : '', isset($args[1]) ? $args[1] : '', $object);
            }
            if ($name === 'startswith') {
                $prefix = isset($args[0]) ? $args[0] : '';
                return substr($object, 0, strlen($prefix)) === $prefix;
            }
            if ($name === 'endswith') {
                $suffix = isset($args[0]) ? $args[0] : '';
                return $suffix === '' || substr($object, -strlen($suffix)) === $suffix;
            }
            if ($name === 'count') {
                $needle = isset($args[0]) ? $args[0] : '';
                if ($needle === '') {
                    return count($this->stringChars($object)) + 1;
                }
                return substr_count($object, $needle);
            }
            if ($name === 'index') {
                $needle = isset($args[0]) ? $args[0] : '';
                $offset = isset($args[1]) ? (int)$args[1] : 0;
                if ($offset < 0) {
                    $offset = max(0, strlen($object) + $offset);
                }
                $pos = strpos($object, $needle, $offset);
                if ($pos === false) {
                    throw new PHPY_Error('ValueError: substring not found');
                }
                return count($this->stringChars(substr($object, 0, $pos)));
            }
            if ($name === 'find') {
                $needle = isset($args[0]) ? $args[0] : '';
                $offset = isset($args[1]) ? (int)$args[1] : 0;
                if ($offset < 0) {
                    $offset = max(0, strlen($object) + $offset);
                }
                $pos = strpos($object, $needle, $offset);
                return $pos === false ? -1 : count($this->stringChars(substr($object, 0, $pos)));
            }
            if ($name === 'rfind') {
                $needle = isset($args[0]) ? $args[0] : '';
                $pos = strrpos($object, $needle);
                return $pos === false ? -1 : count($this->stringChars(substr($object, 0, $pos)));
            }
            if ($name === 'zfill') {
                $width = isset($args[0]) ? (int)$args[0] : 0;
                return str_pad($object, $width, '0', STR_PAD_LEFT);
            }
            if ($name === 'rjust') {
                return str_pad($object, isset($args[0]) ? (int)$args[0] : 0, isset($args[1]) ? $args[1] : ' ', STR_PAD_LEFT);
            }
            if ($name === 'ljust') {
                return str_pad($object, isset($args[0]) ? (int)$args[0] : 0, isset($args[1]) ? $args[1] : ' ', STR_PAD_RIGHT);
            }
            if ($name === 'format') {
                $i = 0;
                $out = '';
                $len = strlen($object);
                for ($pos = 0; $pos < $len; $pos++) {
                    $ch = $object[$pos];
                    if ($ch === '{' && $pos + 1 < $len && $object[$pos + 1] === '{') {
                        $out .= '{';
                        $pos++;
                        continue;
                    }
                    if ($ch === '}' && $pos + 1 < $len && $object[$pos + 1] === '}') {
                        $out .= '}';
                        $pos++;
                        continue;
                    }
                    if ($ch === '}') {
                        throw new PHPY_Error('ValueError: single } encountered in format string');
                    }
                    if ($ch !== '{') {
                        $out .= $ch;
                        continue;
                    }
                    $end = strpos($object, '}', $pos + 1);
                    if ($end === false) {
                        throw new PHPY_Error('ValueError: expected } in format string');
                    }
                    $spec = substr($object, $pos + 1, $end - $pos - 1);
                    $field = $spec;
                    $format = null;
                    if (strpos($spec, ':') !== false) {
                        list($field, $format) = explode(':', $spec, 2);
                    }
                    if ($field !== '' && preg_match('/^\d+$/', $field)) {
                        $value = isset($args[(int)$field]) ? $args[(int)$field] : '';
                    } else {
                        $value = isset($args[$i]) ? $args[$i++] : '';
                    }
                    if ($format !== null) {
                        $out .= $this->applyMiniFormat($value, $format);
                    } else {
                        $out .= $this->format($value);
                    }
                    $pos = $end;
                }
                return $out;
            }
            if ($name === 'encode' || $name === 'decode') {
                return $name === 'encode' ? new PHPY_Bytes($object) : $object;
            }
        }
        if ($object instanceof PHPY_Complex) {
            if ($name === 'real') {
                return $object->real;
            }
            if ($name === 'imag') {
                return $object->imag;
            }
        }
        if ($object instanceof PHPY_MemoryView) {
            if ($name === 'nbytes') {
                return strlen($object->data);
            }
            if ($name === 'tolist') {
                return new PHPY_List(array_values(unpack('C*', $object->data)));
            }
            if ($name === 'tobytes') {
                return new PHPY_Bytes($object->data);
            }
        }
        if ($object instanceof PHPY_Bytes || $object instanceof PHPY_ByteArray) {
            if ($name === 'decode') {
                return $object->data;
            }
            if ($name === 'encode') {
                return $object;
            }
        }
        throw new PHPY_Error("AttributeError: object has no method '" . $name . "'");
    }

    private function getIndex($object, $index)
    {
        if (is_array($object)) {
            $key = is_int($index) ? $index : $this->key($index);
            if (!array_key_exists($key, $object)) {
                throw new PHPY_Error('KeyError: ' . $key);
            }
            return $this->fromPhpValue($object[$key]);
        }
        if ($object instanceof PHPY_List) {
            $i = (int)$index;
            if ($i < 0) {
                $i = count($object->items) + $i;
            }
            if (!array_key_exists($i, $object->items)) {
                throw new PHPY_Error('IndexError: list index out of range');
            }
            return $object->items[$i];
        }
        if ($object instanceof PHPY_Dict) {
            $key = $this->key($index);
            if (!array_key_exists($key, $object->items)) {
                throw new PHPY_Error('KeyError: ' . $key);
            }
            return $object->items[$key];
        }
        if ($object instanceof PHPY_Object) {
            $cls = $this->classForObject($object);
            if ($cls instanceof PHPY_Class) {
                $method = null;
                try {
                    $method = $cls->lookup('__getitem__');
                } catch (PHPY_Error $e) {
                }
                if ($method instanceof PHPY_Function) {
                    $bound = new PHPY_BoundMethod($object, $method);
                    return $bound->call(array($index));
                }
            }
        }
        if ($object instanceof PHPY_Bytes || $object instanceof PHPY_MemoryView) {
            $i = (int)$index;
            $n = strlen($object->data);
            if ($i < 0) {
                $i = $n + $i;
            }
            if ($i < 0 || $i >= $n) {
                throw new PHPY_Error('IndexError: bytes index out of range');
            }
            return ord($object->data[$i]);
        }
        if (is_string($object)) {
            $chars = $this->stringChars($object);
            $i = (int)$index;
            if ($i < 0) {
                $i = count($chars) + $i;
            }
            if ($i < 0 || $i >= count($chars)) {
                throw new PHPY_Error('IndexError: string index out of range');
            }
            return $chars[$i];
        }
        throw new PHPY_Error('TypeError: object is not subscriptable');
    }

    private function getSlice($object, $start, $end, $step = null)
    {
        if ($object instanceof PHPY_List) {
            $n = count($object->items);
            $items = $this->sliceArray($object->items, $start, $end, $step);
            return ($object instanceof PHPY_Tuple) ? new PHPY_Tuple($items) : new PHPY_List($items);
        }
        if ($object instanceof PHPY_Bytes || $object instanceof PHPY_MemoryView) {
            $bytes = str_split($object->data);
            $data = implode('', $this->sliceArray($bytes, $start, $end, $step));
            return $object instanceof PHPY_MemoryView ? new PHPY_MemoryView($data) : new PHPY_Bytes($data);
        }
        if (is_string($object)) {
            $chars = $this->stringChars($object);
            return implode('', $this->sliceArray($chars, $start, $end, $step));
        }
        throw new PHPY_Error('TypeError: object is not sliceable');
    }

    private function sliceArray($items, $start, $end, $step)
    {
        $n = count($items);
        $st = $step === null ? 1 : (int)$step;
        if ($st === 0) {
            throw new PHPY_Error('ValueError: slice step cannot be zero');
        }
        if ($st > 0) {
            $s = $start === null ? 0 : (int)$start;
            $e = $end === null ? $n : (int)$end;
            if ($s < 0) $s += $n;
            if ($e < 0) $e += $n;
            $s = max(0, min($n, $s));
            $e = max(0, min($n, $e));
            $out = array();
            for ($i = $s; $i < $e; $i += $st) {
                $out[] = $items[$i];
            }
            return $out;
        }
        $s = $start === null ? $n - 1 : (int)$start;
        $e = $end === null ? -1 : (int)$end;
        if ($s < 0) $s += $n;
        if ($e < 0 && $end !== null) $e += $n;
        $s = max(-1, min($n - 1, $s));
        $e = max(-1, min($n - 1, $e));
        $out = array();
        for ($i = $s; $i > $e; $i += $st) {
            if ($i >= 0 && $i < $n) {
                $out[] = $items[$i];
            }
        }
        return $out;
    }

    private function setIndex($object, $index, $value)
    {
        if (is_array($object)) {
            throw new PHPY_Error('TypeError: native PHP arrays returned from functions are immutable in PHPY assignment context');
        }
        if ($object instanceof PHPY_List) {
            $object->items[(int)$index] = $value;
            ksort($object->items);
            $object->items = array_values($object->items);
            return;
        }
        if ($object instanceof PHPY_Dict) {
            $key = $this->key($index);
            $object->items[$key] = $value;
            if ($object->envRef instanceof PHPY_Env) {
                $object->envRef->set($key, $value);
            }
            return;
        }
        throw new PHPY_Error('TypeError: object does not support item assignment');
    }

    private function toIterable($value)
    {
        if ($value instanceof PHPY_Object) {
            $iter = $this->toIterator($value);
            $items = array();
            while (true) {
                try {
                    $items[] = $iter->next();
                } catch (PHPY_Error $e) {
                    if ($this->isExceptionName($e, 'StopIteration')) {
                        break;
                    }
                    throw $e;
                }
            }
            return $items;
        }
        if ($value instanceof PHPY_List) {
            return $value->items;
        }
        if ($value instanceof PHPY_Set) {
            return array_values($value->items);
        }
        if ($value instanceof PHPY_MemoryView) {
            return array_values(unpack('C*', $value->data));
        }
        if ($value instanceof PHPY_Iterator) {
            $items = array();
            while (true) {
                try {
                    $items[] = $value->next();
                } catch (PHPY_Error $e) {
                    if ($this->isExceptionName($e, 'StopIteration')) {
                        break;
                    }
                    throw $e;
                }
            }
            return $items;
        }
        if ($value instanceof PHPY_Dict) {
            return array_keys($value->items);
        }
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_MemoryView) {
            return array_values(unpack('C*', $value->data));
        }
        if (is_string($value)) {
            return $this->stringChars($value);
        }
        if (is_array($value)) {
            return $value;
        }
        throw new PHPY_Error('TypeError: object is not iterable');
    }

    private function toIterator($value)
    {
        if ($value instanceof PHPY_Iterator) {
            return $value;
        }
        if ($value instanceof PHPY_List) {
            return new PHPY_Iterator($value);
        }
        if ($value instanceof PHPY_Object && $value->classEnv !== null) {
            if ($value->classEnv->hasLocal('__iter__')) {
                $iterMethod = $value->classEnv->get('__iter__');
                $bound = new PHPY_BoundMethod($value, $iterMethod);
                $iterObj = $bound->call(array());
                if ($iterObj instanceof PHPY_Iterator) {
                    return $iterObj;
                }
                if ($iterObj instanceof PHPY_Object && $iterObj->classEnv !== null && $iterObj->classEnv->hasLocal('__next__')) {
                    $nextMethod = $iterObj->classEnv->get('__next__');
                    return new PHPY_Iterator(null, $iterObj, new PHPY_BoundMethod($iterObj, $nextMethod));
                }
            }
            if ($value->classEnv->hasLocal('__next__')) {
                $nextMethod = $value->classEnv->get('__next__');
                return new PHPY_Iterator(null, $value, new PHPY_BoundMethod($value, $nextMethod));
            }
            throw new PHPY_Error('TypeError: object is not iterable');
        }
        return new PHPY_Iterator($this->toIterable($value));
    }

    private function isExceptionName($e, $name)
    {
        return $this->exceptionRuntime->isExceptionName($e, $name);
    }

    private function classForObject($object)
    {
        if ($object instanceof PHPY_Object && $object->classRef instanceof PHPY_Class) {
            return $object->classRef;
        }
        return null;
    }

    private function isExceptionTypeName($name)
    {
        return $this->exceptionRuntime->isExceptionTypeName($name);
    }

    private function exceptionNameFromMessage($message)
    {
        return $this->exceptionRuntime->exceptionNameFromMessage($message);
    }

    private function exceptionArgsFromMessage($message)
    {
        return $this->exceptionRuntime->exceptionArgsFromMessage($message);
    }

    private function exceptionValueFromThrowable($e)
    {
        return $this->exceptionRuntime->exceptionValueFromThrowable($e);
    }

    private function exceptionMessage($value)
    {
        return $this->exceptionRuntime->exceptionMessage($value);
    }

    private function exceptionMatches($e, $handlerExpr)
    {
        if ($handlerExpr === null) {
            return true;
        }
        $type = $this->evaluate($handlerExpr);
        $name = $this->exceptionNameFromMessage($e instanceof PHPY_Error ? (string)$e->getMessage() : get_class($e));
        if ($type instanceof PHPY_Tuple) {
            foreach ($type->items as $item) {
                if (!$this->isValidExceptionType($item)) {
                    throw new PHPY_Error('TypeError: catching classes that do not inherit from BaseException is not allowed');
                }
            }
            foreach ($type->items as $item) {
                if ($this->exceptionTypeMatchesName($item, $name)) {
                    return true;
                }
            }
            return false;
        }
        if (!$this->isValidExceptionType($type)) {
            return false;
        }
        return $this->exceptionTypeMatchesName($type, $name);
    }

    private function isValidExceptionType($type)
    {
        if ($type instanceof PHPY_Class) {
            return true;
        }
        return is_string($type) && $this->isExceptionTypeName($type);
    }

    private function exceptionTypeMatchesName($type, $name)
    {
        if ($type === 'Exception' || $type === 'BaseException') {
            return true;
        }
        if ($type instanceof PHPY_Class) {
            $thrownClass = $this->lookupClassByName($name);
            if ($thrownClass instanceof PHPY_Class) {
                return $thrownClass->isSubclassOf($type);
            }
            $cls = $type;
            while ($cls instanceof PHPY_Class) {
                if ($cls->name === $name || $cls->name === 'Exception') {
                    return true;
                }
                $cls = $cls->base;
            }
            return false;
        }
        return $type === $name;
    }

    private function lookupClassByName($name)
    {
        try {
            $value = $this->env->get($name);
            if ($value instanceof PHPY_Class) {
                return $value;
            }
        } catch (PHPY_Error $e) {
        }
        try {
            $value = $this->globals->get($name);
            if ($value instanceof PHPY_Class) {
                return $value;
            }
        } catch (PHPY_Error $e) {
        }
        return null;
    }

    private function isRuntimeTypeSpec($type)
    {
        if ($type instanceof PHPY_Class) {
            return true;
        }
        foreach (array('list', 'tuple', 'dict', 'set', 'frozenset', 'bytes', 'bytearray', 'memoryview', 'slice', 'int', 'float', 'complex', 'str', 'bool', 'object', 'type') as $name) {
            try {
                if ($type === $this->globals->get($name)) {
                    return true;
                }
            } catch (PHPY_Error $e) {
            }
        }
        return false;
    }

    private function toPhpArray($value)
    {
        if ($value instanceof PHPY_List) {
            return $value->items;
        }
        if ($value instanceof PHPY_Dict) {
            return $value->items;
        }
        if (is_array($value)) {
            return $value;
        }
        return array($value);
    }

    private function envFromDict($dict, $parent)
    {
        $env = new PHPY_Env($parent);
        if ($dict instanceof PHPY_Dict) {
            foreach ($dict->items as $k => $v) {
                $env->define((string)$k, $v);
            }
        }
        return $env;
    }

    private function globalsEnvForCurrent()
    {
        $env = $this->env;
        $fallback = $this->globals;
        while ($env !== null) {
            if ($env->isGlobalScope()) {
                return $env;
            }
            $fallback = $env;
            $env = $env->parentEnv();
        }
        return $fallback;
    }

    private function copyEnvToDict($env, $dict)
    {
        if (!($dict instanceof PHPY_Dict)) {
            return;
        }
        $dict->items = $env->exportValues();
        if ($dict->envRef instanceof PHPY_Env) {
            foreach ($dict->items as $k => $v) {
                $dict->envRef->define((string)$k, $v);
            }
        }
    }

    private function envForEvalExec($globalsArg, $localsArg, &$globalEnv)
    {
        if (!($globalsArg instanceof PHPY_Dict)) {
            $globalEnv = null;
            return $this->env;
        }
        if ($globalsArg->envRef instanceof PHPY_Env) {
            $globalEnv = $globalsArg->envRef;
        } else {
            $globalEnv = $this->envFromDict($globalsArg, $this->globals);
            $globalEnv->setGlobalScope(true);
        }
        if ($localsArg instanceof PHPY_Dict && $localsArg !== $globalsArg) {
            if ($localsArg->envRef instanceof PHPY_Env) {
                return $localsArg->envRef;
            }
            return $this->envFromDict($localsArg, $globalEnv);
        }
        $env = new PHPY_Env($globalEnv);
        $env->setWriteThroughParent(true);
        return $env;
    }

    private function stringChars($value)
    {
        if ($value === '') {
            return array();
        }
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        return $chars === false ? str_split($value) : $chars;
    }

    private function utf8Codepoint($char)
    {
        if ($char === '') {
            return 0;
        }
        if (function_exists('mb_ord')) {
            return mb_ord($char, 'UTF-8');
        }
        $bytes = array_values(unpack('C*', $char));
        $b0 = $bytes[0];
        if ($b0 < 0x80) {
            return $b0;
        }
        if (($b0 & 0xe0) === 0xc0 && isset($bytes[1])) {
            return (($b0 & 0x1f) << 6) | ($bytes[1] & 0x3f);
        }
        if (($b0 & 0xf0) === 0xe0 && isset($bytes[2])) {
            return (($b0 & 0x0f) << 12) | (($bytes[1] & 0x3f) << 6) | ($bytes[2] & 0x3f);
        }
        if (($b0 & 0xf8) === 0xf0 && isset($bytes[3])) {
            return (($b0 & 0x07) << 18) | (($bytes[1] & 0x3f) << 12) | (($bytes[2] & 0x3f) << 6) | ($bytes[3] & 0x3f);
        }
        return $b0;
    }

    private function utf8Chr($code)
    {
        if ($code < 0 || $code > 0x10ffff) {
            throw new PHPY_Error('ValueError: chr() arg not in range(0x110000)');
        }
        if (function_exists('mb_chr')) {
            return mb_chr($code, 'UTF-8');
        }
        if ($code < 0x80) {
            return chr($code);
        }
        if ($code < 0x800) {
            return chr(0xc0 | ($code >> 6)) . chr(0x80 | ($code & 0x3f));
        }
        if ($code < 0x10000) {
            return chr(0xe0 | ($code >> 12)) . chr(0x80 | (($code >> 6) & 0x3f)) . chr(0x80 | ($code & 0x3f));
        }
        return chr(0xf0 | ($code >> 18)) . chr(0x80 | (($code >> 12) & 0x3f)) . chr(0x80 | (($code >> 6) & 0x3f)) . chr(0x80 | ($code & 0x3f));
    }

    private function phpArgs($args)
    {
        return $this->interop->phpArgs($args);
    }

    private function toPhpValue($value)
    {
        return $this->interop->toPhpValue($value);
    }

    private function toJsonValue($value)
    {
        return $this->interop->toJsonValue($value);
    }

    private function fromPhpValue($value)
    {
        return $this->interop->fromPhpValue($value);
    }

    private function callPhpSymbol($name, $args)
    {
        return $this->interop->callPhpSymbol($name, $args);
    }

    private function toKeyValuePairs($value)
    {
        return $this->interop->toKeyValuePairs($value);
    }

    private function setAdd($set, $value)
    {
        $set->items[$this->key($value)] = $value;
    }

    private function setFromIterable($value)
    {
        $set = new PHPY_Set();
        foreach ($this->toIterable($value) as $item) {
            $this->setAdd($set, $item);
        }
        return $set;
    }

    private function setBinary($op, $a, $b)
    {
        if (!($a instanceof PHPY_Set) || !($b instanceof PHPY_Set)) {
            throw new PHPY_Error('TypeError: unsupported set operand');
        }
        $out = new PHPY_Set();
        if ($op === '|' || $op === '^') {
            foreach ($a->items as $k => $v) {
                if ($op === '|' || !array_key_exists($k, $b->items)) {
                    $out->items[$k] = $v;
                }
            }
            foreach ($b->items as $k => $v) {
                if ($op === '|' || !array_key_exists($k, $a->items)) {
                    $out->items[$k] = $v;
                }
            }
            return $out;
        }
        if ($op === '&') {
            foreach ($a->items as $k => $v) {
                if (array_key_exists($k, $b->items)) {
                    $out->items[$k] = $v;
                }
            }
            return $out;
        }
        if ($op === '-') {
            foreach ($a->items as $k => $v) {
                if (!array_key_exists($k, $b->items)) {
                    $out->items[$k] = $v;
                }
            }
            return $out;
        }
        throw new PHPY_Error('TypeError: unsupported set operand');
    }

    private function contains($container, $needle)
    {
        if ($container instanceof PHPY_List) {
            foreach ($container->items as $item) {
                if ($this->valueEquals($item, $needle)) {
                    return true;
                }
            }
            return false;
        }
        if ($container instanceof PHPY_Dict) {
            return array_key_exists($this->key($needle), $container->items);
        }
        if ($container instanceof PHPY_Set) {
            return array_key_exists($this->key($needle), $container->items);
        }
        if (is_string($container)) {
            return strpos($container, (string)$needle) !== false;
        }
        return false;
    }

    private function valueEquals($a, $b)
    {
        if ($a instanceof PHPY_Object && $a->classRef instanceof PHPY_Class) {
            try {
                $method = $a->classRef->lookup('__eq__');
                if ($method instanceof PHPY_Function) {
                    $bound = new PHPY_BoundMethod($a, $method);
                    return $this->truthy($bound->call(array($b)));
                }
            } catch (PHPY_Error $e) {
            }
        }
        if ($a instanceof PHPY_List && $b instanceof PHPY_List) {
            if (get_class($a) !== get_class($b)) {
                return false;
            }
            return $a->items == $b->items;
        }
        if ($a instanceof PHPY_Dict && $b instanceof PHPY_Dict) {
            return $a->items == $b->items;
        }
        if ($a instanceof PHPY_Set && $b instanceof PHPY_Set) {
            if (count($a->items) !== count($b->items)) {
                return false;
            }
            foreach ($a->items as $k => $v) {
                if (!array_key_exists($k, $b->items)) {
                    return false;
                }
            }
            return true;
        }
        if ($a instanceof PHPY_Bytes && $b instanceof PHPY_Bytes) {
            return $a->data === $b->data;
        }
        if ($a instanceof PHPY_PhpMember && $b instanceof PHPY_PhpMember) {
            return $a->object === $b->object && $a->name === $b->name;
        }
        if ($a instanceof PHPY_BoundMethod && $b instanceof PHPY_BoundMethod) {
            return $a->sameBinding($b);
        }
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a == $b;
        }
        return $a === $b;
    }

    private function richCompare($a, $b, $methodName, $fallback)
    {
        if ($a instanceof PHPY_Object && $a->classRef instanceof PHPY_Class) {
            try {
                $method = $a->classRef->lookup($methodName);
                if ($method instanceof PHPY_Function) {
                    $bound = new PHPY_BoundMethod($a, $method);
                    return $this->truthy($bound->call(array($b)));
                }
            } catch (PHPY_Error $e) {
            }
        }
        return $this->compareFallback($fallback, $a, $b);
    }

    private function valueLess($a, $b)
    {
        if ($a instanceof PHPY_Tuple && $b instanceof PHPY_Tuple) {
            $n = min(count($a->items), count($b->items));
            for ($i = 0; $i < $n; $i++) {
                if ($this->valueEquals($a->items[$i], $b->items[$i])) {
                    continue;
                }
                return $this->valueLess($a->items[$i], $b->items[$i]);
            }
            return count($a->items) < count($b->items);
        }
        if ($a instanceof PHPY_List && $b instanceof PHPY_List) {
            return $this->valueLess(new PHPY_Tuple($a->items), new PHPY_Tuple($b->items));
        }
        return $a < $b;
    }

    private function minMaxValue($args, $wantMax)
    {
        $items = array();
        $keyFn = null;
        foreach ($args as $arg) {
            if (is_array($arg) && isset($arg['__phpy_kwarg__'])) {
                if ($arg['name'] === 'key') {
                    $keyFn = $arg['value'];
                    continue;
                }
                throw new PHPY_Error('TypeError: unexpected keyword argument');
            }
            $items[] = $arg;
        }
        if (count($items) === 1) {
            $items = $this->toIterable($items[0]);
        }
        if (count($items) === 0) {
            throw new PHPY_Error('ValueError: empty sequence');
        }
        $best = $items[0];
        $bestKey = $keyFn === null ? $best : $this->callValue($keyFn, array($best));
        for ($i = 1; $i < count($items); $i++) {
            $item = $items[$i];
            $itemKey = $keyFn === null ? $item : $this->callValue($keyFn, array($item));
            $better = $wantMax ? $this->valueLess($bestKey, $itemKey) : $this->valueLess($itemKey, $bestKey);
            if ($better) {
                $best = $item;
                $bestKey = $itemKey;
            }
        }
        return $best;
    }

    private function truthy($value)
    {
        if ($value === null || $value === false) {
            return false;
        }
        if ($value === 0 || $value === 0.0 || $value === '') {
            return false;
        }
        if ($value instanceof Countable) {
            return count($value) > 0;
        }
        return true;
    }

    private function key($value)
    {
        if (is_int($value) || is_string($value)) {
            return (string)$value;
        }
        if (is_bool($value)) {
            return $value ? 'True' : 'False';
        }
        if ($value === null) {
            return 'None';
        }
        if ($value instanceof PHPY_Dict || ($value instanceof PHPY_Set && !($value instanceof PHPY_FrozenSet)) || ($value instanceof PHPY_ByteArray || ($value instanceof PHPY_List && !($value instanceof PHPY_Tuple)))) {
            throw new PHPY_Error('TypeError: unhashable type');
        }
        if ($value instanceof PHPY_Tuple) {
            $parts = array();
            foreach ($value->items as $item) {
                $parts[] = $this->key($item);
            }
            return 'tuple:(' . implode(',', $parts) . ')';
        }
        if ($value instanceof PHPY_Bytes || $value instanceof PHPY_ByteArray) {
            return 'bytes:' . $value->data;
        }
        if ($value instanceof PHPY_FrozenSet) {
            $parts = array_keys($value->items);
            sort($parts);
            return 'frozenset:{' . implode(',', $parts) . '}';
        }
        return (string)$value;
    }

    private function floatRepr($value)
    {
        if (is_nan($value)) {
            return 'nan';
        }
        if (is_infinite($value)) {
            return $value < 0 ? '-inf' : 'inf';
        }
        if ($value == 0.0 && strpos((string)json_encode($value), '-') === 0) {
            return '-0.0';
        }
        if (floor($value) == $value) {
            return number_format($value, 1, '.', '');
        }
        return (string)$value;
    }

    public function format($value)
    {
        return $this->valueFormatter->format($value);
    }

    private function repr($value)
    {
        return $this->valueFormatter->repr($value);
    }

    private function defineBuiltin($name)
    {
        $this->globals->define($name, new PHPY_NativeCallable($this, 'callBuiltin', $name));
    }

    private function installBuiltinCore($self)
    {
        foreach (array('print', 'open', 'len', 'range') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinText($self)
    {
        foreach (array('ord', 'chr', 'object', 'super') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinBridge($self)
    {
        foreach (array('__import__', '__phpy_json_loads', '__phpy_json_dumps', '__phpy_php', '__phpy_add_path') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinFormatting($self)
    {
        foreach (array('str', 'repr', 'ascii', 'format') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinBaseTypes($self)
    {
        foreach (array('property', 'slice', 'staticmethod', 'classmethod', 'callable', 'hash', 'int', 'float', 'complex', 'bool', 'bytes', 'bytearray', 'memoryview', 'list', 'tuple', 'dict', 'set', 'frozenset') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinCollections($self)
    {
        foreach (array('sum', 'sorted', 'reversed', 'isinstance', 'issubclass', 'abs', 'min', 'max', 'id', 'hex', 'oct', 'bin', 'pow', 'round', 'any', 'all', 'enumerate', 'iter', 'aiter', 'next', 'anext') as $name) $this->defineBuiltin($name);
    }

    private function installBuiltinExecution($self)
    {
        foreach (array('compile', 'eval', 'exec', 'globals', 'locals', 'vars', 'dir', 'type', 'map', 'filter', 'zip', 'exit', 'quit', 'breakpoint', 'help', 'input', 'divmod', 'setattr', 'delattr', 'getattr', 'hasattr') as $name) $this->defineBuiltin($name);
        foreach (array('copyright', 'credits', 'license') as $name) $this->defineBuiltin($name);
    }

    public function callBuiltin($args, $name)
    {
        switch ($name) {
            case 'print':
                $parts = array();
                foreach ($args as $arg) $parts[] = $this->format($arg);
                echo implode(' ', $parts) . PHP_EOL;
                return null;
            case 'open':
                return new PHPY_File(isset($args[0]) ? (string)$args[0] : '', isset($args[1]) ? (string)$args[1] : 'r');
            case 'len':
                $v = isset($args[0]) ? $args[0] : null;
                if ($v instanceof Countable) return count($v);
                if (is_string($v)) return count($this->stringChars($v));
                if ($v instanceof PHPY_Object && $v->classRef instanceof PHPY_Class) {
                    try {
                        $method = $v->classRef->lookup('__len__');
                        if ($method instanceof PHPY_Function) {
                            $bound = new PHPY_BoundMethod($v, $method);
                            return (int)$bound->call(array());
                        }
                    } catch (PHPY_Error $e) {
                    }
                }
                throw new PHPY_Error('TypeError: len() unsupported');
            case 'range':
                $argc = count($args);
                if ($argc === 1) {
                    $start = 0; $stop = (int)$args[0]; $step = 1;
                } elseif ($argc === 2) {
                    $start = (int)$args[0]; $stop = (int)$args[1]; $step = 1;
                } elseif ($argc === 3) {
                    $start = (int)$args[0]; $stop = (int)$args[1]; $step = (int)$args[2];
                } else {
                    throw new PHPY_Error('TypeError: range() expects 1 to 3 args');
                }
                if ($step === 0) throw new PHPY_Error('ValueError: range() arg 3 must not be zero');
                $items = array();
                if ($step > 0) {
                    for ($i = $start; $i < $stop; $i += $step) $items[] = $i;
                } else {
                    for ($i = $start; $i > $stop; $i += $step) $items[] = $i;
                }
                return new PHPY_List($items);
            case 'ord':
                $ch = isset($args[0]) ? (string)$args[0] : '';
                if (count($this->stringChars($ch)) !== 1) throw new PHPY_Error('TypeError: ord() expected a character');
                return $this->utf8Codepoint($ch);
            case 'chr':
                return $this->utf8Chr(isset($args[0]) ? (int)$args[0] : 0);
            case 'object':
                return new PHPY_Object();
            case 'super':
                if (count($args) === 0) {
                    try {
                        $obj = $this->env->hasLocal('self') ? $this->env->get('self') : $this->env->get('cls');
                        return new PHPY_Super($this->env->get('__class__'), $obj);
                    } catch (PHPY_Error $e) {
                        throw new PHPY_Error('RuntimeError: super(): no arguments');
                    }
                }
                if (isset($args[0]) && $args[0] instanceof PHPY_Class && isset($args[1]) && $args[1] instanceof PHPY_Object) {
                    $objClass = $this->classForObject($args[1]);
                    if (!($objClass instanceof PHPY_Class) || !$objClass->isSubclassOf($args[0])) {
                        throw new PHPY_Error('TypeError: super(type, obj): obj must be an instance or subtype of type');
                    }
                }
                return new PHPY_Super(isset($args[0]) ? $args[0] : null, isset($args[1]) ? $args[1] : null);
            case '__import__':
                $module = $this->loadModule(isset($args[0]) ? (string)$args[0] : '');
                if ($module instanceof PHPY_PhpSymbol) throw new PHPY_Error('ImportError: No module named ' . (isset($args[0]) ? (string)$args[0] : ''));
                return $module;
            case '__phpy_json_loads':
                return $this->fromPhpValue(json_decode(isset($args[0]) ? (string)$args[0] : '', true));
            case '__phpy_json_dumps':
                return $this->builtinJsonDumps($args);
            case '__phpy_php':
                return $this->callPhpSymbol(isset($args[0]) ? (string)$args[0] : '', array_slice($args, 1));
            case '__phpy_add_path':
                $this->addPath(isset($args[0]) ? (string)$args[0] : '');
                return null;
            case 'str':
                return $this->format(isset($args[0]) ? $args[0] : '');
            case 'repr':
                return $this->repr(isset($args[0]) ? $args[0] : null);
            case 'ascii':
                return $this->asciiRepr(isset($args[0]) ? $args[0] : null);
            case 'format':
                $value = isset($args[0]) ? $args[0] : null;
                $spec = isset($args[1]) ? (string)$args[1] : '';
                return $spec === '' ? $this->format($value) : $this->applyMiniFormat($value, $spec);
            case 'property':
                return new PHPY_Property(isset($args[0]) ? $args[0] : null, isset($args[1]) ? $args[1] : null);
            case 'slice':
                if (count($args) === 1) return new PHPY_Slice(null, $args[0], null);
                return new PHPY_Slice(isset($args[0]) ? $args[0] : null, isset($args[1]) ? $args[1] : null, isset($args[2]) ? $args[2] : null);
            case 'staticmethod':
                return new PHPY_StaticMethod(isset($args[0]) ? $args[0] : null);
            case 'classmethod':
                return new PHPY_ClassMethod(isset($args[0]) ? $args[0] : null);
            case 'callable':
                return $this->builtinCallable(isset($args[0]) ? $args[0] : null);
            case 'hash':
                return $this->hashValue(isset($args[0]) ? $args[0] : null);
            case 'int':
                return $this->builtinInt($args);
            case 'float':
                return $this->builtinFloat($args);
            case 'complex':
                if (count($args) === 0) return new PHPY_Complex();
                if (count($args) === 1 && is_string($args[0])) return new PHPY_Complex(0.0, (float)str_replace(array('j', 'J'), '', trim((string)$args[0])));
                return new PHPY_Complex(isset($args[0]) ? (float)$args[0] : 0.0, isset($args[1]) ? (float)$args[1] : 0.0);
            case 'bool':
                if (count($args) > 1) throw new PHPY_Error('TypeError: bool expected at most 1 argument');
                return $this->truthy(isset($args[0]) ? $args[0] : false);
            case 'bytes':
                return $this->builtinBytes($args, false);
            case 'bytearray':
                return $this->builtinBytes($args, true);
            case 'memoryview':
                return new PHPY_MemoryView(isset($args[0]) ? $args[0] : '');
            case 'list':
                return $this->builtinListTuple($args, false);
            case 'tuple':
                return $this->builtinListTuple($args, true);
            case 'dict':
                if (count($args) > 1) throw new PHPY_Error('TypeError: dict expected at most 1 argument');
                $d = new PHPY_Dict();
                if (isset($args[0])) foreach ($this->toKeyValuePairs($args[0]) as $pair) $d->items[$this->key($pair[0])] = $pair[1];
                return $d;
            case 'set':
                if (count($args) > 1) throw new PHPY_Error('TypeError: set expected at most 1 argument');
                return isset($args[0]) ? $this->setFromIterable($args[0]) : new PHPY_Set();
            case 'frozenset':
                if (count($args) > 1) throw new PHPY_Error('TypeError: frozenset expected at most 1 argument');
                $set = isset($args[0]) ? $this->setFromIterable($args[0]) : new PHPY_Set();
                return new PHPY_FrozenSet($set->items);
            case 'sum':
                $total = 0;
                foreach ($this->toIterable(isset($args[0]) ? $args[0] : new PHPY_List()) as $item) $total += $item;
                return $total;
            case 'sorted':
                return $this->builtinSorted($args);
            case 'reversed':
                return new PHPY_List(array_reverse(isset($args[0]) ? $this->toIterable($args[0]) : array()));
            case 'isinstance':
                return $this->builtinIsInstance($args);
            case 'issubclass':
                return $this->builtinIsSubclass($args);
            case 'abs':
                return abs(isset($args[0]) ? $args[0] : 0);
            case 'min':
                return $this->minMaxValue($args, false);
            case 'max':
                return $this->minMaxValue($args, true);
            case 'id':
                $idv = isset($args[0]) ? $args[0] : null;
                if (is_string($idv) && strlen($idv) < 16) return null;
                if (!is_object($idv) && !is_string($idv)) return null;
                return is_object($idv) ? PHPY_Runtime::objectId($idv) : crc32(gettype($idv) . ':' . serialize($idv));
            case 'hex':
            case 'oct':
            case 'bin':
                return $this->builtinBaseNumber($name, $args);
            case 'pow':
                $base = isset($args[0]) ? $args[0] : 0; $exp = isset($args[1]) ? $args[1] : 0;
                return isset($args[2]) ? ((int)pow($base, $exp)) % (int)$args[2] : pow($base, $exp);
            case 'round':
                $rv = isset($args[0]) ? $args[0] : 0;
                if (isset($args[1])) {
                    $precision = (int)$args[1]; $r = round($rv, $precision);
                    return $precision === 0 ? (float)$r : $r;
                }
                return (int)round($rv);
            case 'any':
                foreach ($this->toIterable(isset($args[0]) ? $args[0] : new PHPY_List()) as $item) if ($this->truthy($item)) return true;
                return false;
            case 'all':
                foreach ($this->toIterable(isset($args[0]) ? $args[0] : new PHPY_List()) as $item) if (!$this->truthy($item)) return false;
                return true;
            case 'enumerate':
                $items = $this->toIterable(isset($args[0]) ? $args[0] : new PHPY_List()); $start = isset($args[1]) ? (int)$args[1] : 0; $out = array();
                foreach ($items as $item) $out[] = new PHPY_Tuple(array($start++, $item));
                return new PHPY_List($out);
            case 'iter':
            case 'aiter':
                return $this->toIterator(isset($args[0]) ? $args[0] : new PHPY_List());
            case 'next':
                if (isset($args[0]) && $args[0] instanceof PHPY_Iterator) {
                    try {
                        return $args[0]->next();
                    } catch (PHPY_Error $e) {
                        if (isset($args[1]) && strpos((string)$e->getMessage(), 'StopIteration') === 0) return $args[1];
                        throw $e;
                    }
                }
                throw new PHPY_Error('StopIteration');
            case 'anext':
                return $this->callValue($this->globals->get('next'), $args);
            case 'compile':
                return isset($args[0]) ? $args[0] : '';
            case 'eval':
                return $this->builtinEval($args);
            case 'exec':
                return $this->builtinExec($args);
            case 'globals':
                $env = $this->globalsEnvForCurrent();
                return new PHPY_Dict($env->exportValues(), $env);
            case 'locals':
                return new PHPY_Dict($this->env->exportValues(), $this->env);
            case 'vars':
                return $this->builtinVars($args);
            case 'dir':
                return $this->builtinDir($args);
            case 'type':
                return $this->builtinType($args);
            case 'map':
                $fn = isset($args[0]) ? $args[0] : null;
                $iter = $this->toIterator(isset($args[1]) ? $args[1] : new PHPY_List());
                return new PHPY_Iterator(null, null, new PHPY_NativeCallable($this, 'nativeMapNext', array('fn' => $fn, 'iter' => $iter)));
            case 'filter':
                return $this->builtinFilter($args);
            case 'zip':
                return $this->builtinZip($args);
            case 'exit':
            case 'quit':
                throw new PHPY_Error('SystemExit');
            case 'breakpoint':
            case 'help':
                return null;
            case 'input':
                if (isset($args[0])) echo (string)$args[0];
                $line = fgets(STDIN);
                return $line === false ? '' : rtrim($line, "\r\n");
            case 'copyright':
            case 'credits':
            case 'license':
                return $name;
            case 'divmod':
                $a = isset($args[0]) ? $args[0] : 0; $b = isset($args[1]) ? $args[1] : 1; $q = floor($a / $b);
                return new PHPY_List(is_float($a) || is_float($b) ? array($q, $a - $q * $b) : array((int)$q, (int)($a - $q * $b)));
            case 'setattr':
                return $this->builtinSetAttr($args);
            case 'delattr':
                return $this->builtinDelAttr($args);
            case 'getattr':
                return $this->builtinGetAttr($args);
            case 'hasattr':
                try {
                    $this->callValue($this->globals->get('getattr'), array(isset($args[0]) ? $args[0] : null, isset($args[1]) ? $args[1] : ''));
                    return true;
                } catch (PHPY_Error $e) {
                    return false;
                }
        }
        throw new PHPY_Error('NameError: builtin not found: ' . $name);
    }

    private function builtinJsonDumps($args)
    {
        $value = isset($args[0]) ? $args[0] : null;
        $indent = isset($args[1]) ? $args[1] : null;
        if ($value instanceof PHPY_Dict) {
            foreach (array_keys($value->items) as $key) {
                if (!is_string($key) || preg_match('/^-?\d+$/', $key)) {
                    throw new PHPY_Error('TypeError: json object keys must be strings');
                }
            }
        }
        $json = PHPY_Runtime::jsonEncode($this->toJsonValue($value), $indent !== null);
        if ($json === false) {
            throw new PHPY_Error('TypeError: object is not JSON serializable');
        }
        if ($indent !== null && !defined('JSON_PRETTY_PRINT')) {
            $json = json_encode($this->toJsonValue($value));
        }
        return str_replace(array(',', ':'), array(', ', ': '), $json);
    }

    private function asciiRepr($value)
    {
        $repr = $this->repr($value);
        return preg_replace_callback('/[\x80-\x{10ffff}]/u', array($this, 'asciiMatch'), $repr);
    }

    public function asciiMatch($m)
    {
        $code = $this->utf8Codepoint($m[0]);
        if ($code <= 0xffff) {
            return sprintf('\\u%04x', $code);
        }
        return sprintf('\\U%08x', $code);
    }

    private function builtinCallable($value)
    {
        if ($value instanceof PHPY_Function || $value instanceof PHPY_Lambda || $value instanceof PHPY_BoundMethod || $value instanceof PHPY_Class || $value instanceof PHPY_PhpSymbol || $value instanceof PHPY_PhpMember || PHPY_Runtime::isNativeCallable($value)) {
            return true;
        }
        if ($value instanceof PHPY_Object && $value->classEnv !== null) {
            try {
                $cls = $this->classForObject($value);
                return $cls instanceof PHPY_Class && $cls->lookup('__call__') instanceof PHPY_Function;
            } catch (PHPY_Error $e) {
            }
        }
        return false;
    }

    private function builtinInt($args)
    {
        $value = isset($args[0]) ? $args[0] : 0;
        $hasBase = isset($args[1]);
        $base = $hasBase ? (int)$args[1] : 10;
        if (is_bool($value)) return $value ? 1 : 0;
        if ($hasBase && !is_string($value) && !($value instanceof PHPY_Bytes)) {
            throw new PHPY_Error('TypeError: int() base must be used with string');
        }
        if (is_string($value)) {
            $text = trim($value);
            $sign = 1;
            if ($text !== '' && ($text[0] === '-' || $text[0] === '+')) {
                $sign = $text[0] === '-' ? -1 : 1;
                $text = substr($text, 1);
            }
            if ($base === 16 && stripos($text, '0x') === 0) $text = substr($text, 2);
            elseif ($base === 8 && stripos($text, '0o') === 0) $text = substr($text, 2);
            elseif ($base === 2 && stripos($text, '0b') === 0) $text = substr($text, 2);
            $digits = $base <= 10 ? substr('0123456789', 0, $base) : '0123456789abcdefghijklmnopqrstuvwxyz';
            if ($text === '' || preg_match('/^[' . preg_quote($digits, '/') . ']+$/i', $text) !== 1) {
                throw new PHPY_Error('ValueError: invalid literal for int()');
            }
            return $sign * intval($text, $base);
        }
        return intval($value);
    }

    private function builtinFloat($args)
    {
        $value = isset($args[0]) ? $args[0] : 0;
        if (is_string($value)) {
            $lower = strtolower($value);
            if ($lower === 'inf' || $lower === '+inf') return INF;
            if ($lower === '-inf') return -INF;
            if ($lower === 'nan') return NAN;
            if (preg_match('/^[+-]?((\d+(\.\d*)?)|(\.\d+))([eE][+-]?\d+)?$/', trim($value)) !== 1) {
                throw new PHPY_Error('ValueError: could not convert string to float');
            }
            return floatval($value);
        }
        if (is_array($value) || $value instanceof PHPY_List || $value instanceof PHPY_Dict || $value instanceof PHPY_Object) {
            throw new PHPY_Error('TypeError: float() argument must be a string or a real number');
        }
        return floatval($value);
    }

    private function builtinBytes($args, $mutable)
    {
        if (!isset($args[0])) return $mutable ? new PHPY_ByteArray('') : new PHPY_Bytes('');
        $v = $args[0];
        if ($v instanceof PHPY_Bytes || $v instanceof PHPY_ByteArray || $v instanceof PHPY_MemoryView) return $mutable ? new PHPY_ByteArray($v->data) : new PHPY_Bytes($v->data);
        if (is_string($v)) return $mutable ? new PHPY_ByteArray($v) : new PHPY_Bytes($v);
        $out = '';
        foreach ($this->toIterable($v) as $item) {
            $byte = (int)$item;
            if ($byte < 0 || $byte > 255) throw new PHPY_Error($mutable ? 'ValueError: byte must be in range(0, 256)' : 'ValueError: bytes must be in range(0, 256)');
            $out .= chr($byte);
        }
        return $mutable ? new PHPY_ByteArray($out) : new PHPY_Bytes($out);
    }

    private function builtinListTuple($args, $tuple)
    {
        if (count($args) > 1) throw new PHPY_Error($tuple ? 'TypeError: tuple expected at most 1 argument' : 'TypeError: list expected at most 1 argument');
        if (count($args) === 0) return $tuple ? new PHPY_Tuple() : new PHPY_List();
        $v = $args[0];
        if ($v instanceof PHPY_List) return $tuple ? new PHPY_Tuple($v->items) : new PHPY_List($v->items);
        if ($v instanceof PHPY_Dict) return $tuple ? new PHPY_Tuple(array_keys($v->items)) : new PHPY_List(array_keys($v->items));
        if (is_string($v)) return $tuple ? new PHPY_Tuple($this->stringChars($v)) : new PHPY_List($this->stringChars($v));
        $items = is_array($v) ? $v : $this->toIterable($v);
        return $tuple ? new PHPY_Tuple($items) : new PHPY_List($items);
    }

    private function builtinSorted($args)
    {
        $items = isset($args[0]) ? $this->toPhpArray($args[0]) : array();
        $key = null;
        $reverse = false;
        foreach ($args as $arg) {
            if (is_array($arg) && isset($arg['__phpy_kwarg__'])) {
                if ($arg['name'] === 'key') $key = $arg['value'];
                elseif ($arg['name'] === 'reverse') $reverse = $this->truthy($arg['value']);
            }
        }
        if ($key !== null) {
            $oldSortKey = $this->sortKeyCallable;
            $this->sortKeyCallable = $key;
            usort($items, array($this, 'compareSortItems'));
            $this->sortKeyCallable = $oldSortKey;
        } else {
            sort($items);
        }
        if ($reverse) $items = array_reverse($items);
        return new PHPY_List($items);
    }

    private function builtinIsInstance($args)
    {
        $value = isset($args[0]) ? $args[0] : null;
        $type = isset($args[1]) ? $args[1] : null;
        if ($type instanceof PHPY_Tuple) {
            foreach ($type->items as $item) {
                if (!$this->isRuntimeTypeSpec($item)) throw new PHPY_Error('TypeError: isinstance() arg 2 must be a type or tuple of types');
                if ($this->callValue($this->globals->get('isinstance'), array($value, $item))) return true;
            }
            return false;
        }
        if ($type instanceof PHPY_Class) {
            if ($value instanceof PHPY_Object && $value->classRef instanceof PHPY_Class) return $value->classRef->isSubclassOf($type);
            if ($value instanceof PHPY_Class) return $type === $this->globals->get('object') || $type === $this->globals->get('type');
            return false;
        }
        if ($type === $this->globals->get('list')) return $value instanceof PHPY_List && !($value instanceof PHPY_Tuple);
        if ($type === $this->globals->get('tuple')) return $value instanceof PHPY_Tuple;
        if ($type === $this->globals->get('dict')) return $value instanceof PHPY_Dict;
        if ($type === $this->globals->get('set')) return $value instanceof PHPY_Set && !($value instanceof PHPY_FrozenSet);
        if ($type === $this->globals->get('frozenset')) return $value instanceof PHPY_FrozenSet;
        if ($type === $this->globals->get('bytes')) return $value instanceof PHPY_Bytes && !($value instanceof PHPY_ByteArray);
        if ($type === $this->globals->get('bytearray')) return $value instanceof PHPY_ByteArray;
        if ($type === $this->globals->get('memoryview')) return $value instanceof PHPY_MemoryView;
        if ($type === $this->globals->get('complex')) return $value instanceof PHPY_Complex;
        if ($type === $this->globals->get('int')) return is_int($value);
        if ($type === $this->globals->get('float')) return is_float($value);
        if ($type === $this->globals->get('str')) return is_string($value);
        if ($type === $this->globals->get('bool')) return is_bool($value);
        if ($type === $this->globals->get('object')) return true;
        if ($type === $this->globals->get('type')) return $value instanceof PHPY_Class || $value === $this->globals->get('object') || $value === $this->globals->get('type');
        throw new PHPY_Error('TypeError: isinstance() arg 2 must be a type or tuple of types');
    }

    private function builtinIsSubclass($args)
    {
        $sub = isset($args[0]) ? $args[0] : null;
        $sup = isset($args[1]) ? $args[1] : null;
        if ($sup instanceof PHPY_Tuple) {
            foreach ($sup->items as $item) if ($this->callValue($this->globals->get('issubclass'), array($sub, $item))) return true;
            return false;
        }
        if (!$this->isRuntimeTypeSpec($sub) || !$this->isRuntimeTypeSpec($sup)) throw new PHPY_Error('TypeError: issubclass() arg must be a class');
        if ($sub === $sup || $sup === $this->globals->get('object')) return true;
        if ($sup === $this->globals->get('type')) return $sub === $this->globals->get('type');
        return $sub instanceof PHPY_Class && $sup instanceof PHPY_Class ? $sub->isSubclassOf($sup) : false;
    }

    private function builtinBaseNumber($name, $args)
    {
        $n = isset($args[0]) ? (int)$args[0] : 0;
        if ($name === 'hex') return $n < 0 ? '-0x' . dechex(-$n) : '0x' . dechex($n);
        if ($name === 'oct') return $n < 0 ? '-0o' . decoct(-$n) : '0o' . decoct($n);
        return $n < 0 ? '-0b' . decbin(-$n) : '0b' . decbin($n);
    }

    private function builtinEval($args)
    {
        $source = isset($args[0]) ? (string)$args[0] : '';
        if (isset($args[1]) && $args[1] instanceof PHPY_Dict) {
            $globalEnv = null;
            $locals = isset($args[2]) ? $args[2] : $args[1];
            $env = $this->envForEvalExec($args[1], $locals, $globalEnv);
            return $this->evalExpressionInEnvSource($source, $env);
        }
        return $this->evalExpressionInCurrentEnv($source);
    }

    private function builtinExec($args)
    {
        $source = isset($args[0]) ? (string)$args[0] : '';
        if (isset($args[1]) && $args[1] instanceof PHPY_Dict) {
            $globalEnv = null;
            $locals = isset($args[2]) ? $args[2] : $args[1];
            $env = $this->envForEvalExec($args[1], $locals, $globalEnv);
            $result = $this->evalSourceInEnv($source, $env);
            if ($locals instanceof PHPY_Dict && $locals !== $args[1]) {
                $this->copyEnvToDict($env, $locals);
                if ($globalEnv !== null) $this->copyEnvToDict($globalEnv, $args[1]);
            } else {
                $this->copyEnvToDict($globalEnv !== null ? $globalEnv : $env, $args[1]);
            }
            return $result;
        }
        return $this->evalSourceInCurrentEnv($source);
    }

    private function builtinVars($args)
    {
        if (!isset($args[0])) return new PHPY_Dict($this->env->exportValues(), $this->env);
        $v = $args[0];
        if ($v instanceof PHPY_Object) return new PHPY_Dict($v->attrs);
        if ($v instanceof PHPY_Class) return new PHPY_Dict($v->env->exportValues(), $v->env);
        if ($v instanceof PHPY_Module) return new PHPY_Dict($v->env->exportValues(), $v->env);
        throw new PHPY_Error('TypeError: vars() argument must have __dict__ attribute');
    }

    private function builtinDir($args)
    {
        $names = array();
        if (!isset($args[0])) {
            $names = array_keys($this->env->exportValues());
        } else {
            $v = $args[0];
            if ($v instanceof PHPY_Module || $v instanceof PHPY_Class) {
                $names = array_keys($v->env->exportValues());
            } elseif ($v instanceof PHPY_Object) {
                $names = array_keys($v->attrs);
                if ($v->classEnv !== null) $names = array_merge($names, array_keys($v->classEnv->exportValues()));
            }
        }
        sort($names);
        return new PHPY_List(array_values(array_unique($names)));
    }

    private function builtinType($args)
    {
        $v = isset($args[0]) ? $args[0] : null;
        if ($v instanceof PHPY_ExceptionValue) return $v->name;
        if ($v instanceof PHPY_Class || $v === $this->globals->get('type') || $v === $this->globals->get('object')) return $this->globals->get('type');
        if ($v instanceof PHPY_Object && $v->classRef instanceof PHPY_Class) return $v->classRef;
        if ($v instanceof PHPY_ByteArray) return $this->globals->get('bytearray');
        if ($v instanceof PHPY_Bytes) return $this->globals->get('bytes');
        if ($v instanceof PHPY_MemoryView) return $this->globals->get('memoryview');
        if ($v instanceof PHPY_Complex) return $this->globals->get('complex');
        if ($v instanceof PHPY_Slice) return $this->globals->get('slice');
        if ($v instanceof PHPY_List && !($v instanceof PHPY_Tuple)) return $this->globals->get('list');
        if ($v instanceof PHPY_Tuple) return $this->globals->get('tuple');
        if ($v instanceof PHPY_Dict) return $this->globals->get('dict');
        if ($v instanceof PHPY_FrozenSet) return $this->globals->get('frozenset');
        if ($v instanceof PHPY_Set) return $this->globals->get('set');
        if (is_string($v)) return $this->globals->get('str');
        if (is_bool($v)) return $this->globals->get('bool');
        if (is_int($v)) return $this->globals->get('int');
        if (is_float($v)) return $this->globals->get('float');
        return $this->globals->get('object');
    }

    private function builtinFilter($args)
    {
        $fn = isset($args[0]) ? $args[0] : null;
        $items = $this->toIterable(isset($args[1]) ? $args[1] : new PHPY_List());
        $out = array();
        foreach ($items as $item) {
            if ($fn === null ? $this->truthy($item) : $this->truthy($this->callValue($fn, array($item)))) $out[] = $item;
        }
        return new PHPY_List($out);
    }

    private function builtinZip($args)
    {
        $iterables = array();
        $minLen = null;
        foreach ($args as $arg) {
            $items = $this->toIterable($arg);
            $iterables[] = $items;
            $minLen = $minLen === null ? count($items) : min($minLen, count($items));
        }
        $out = array();
        if ($minLen === null) return new PHPY_List();
        for ($i = 0; $i < $minLen; $i++) {
            $row = array();
            foreach ($iterables as $items) $row[] = $items[$i];
            $out[] = new PHPY_Tuple($row);
        }
        return new PHPY_List($out);
    }

    private function builtinSetAttr($args)
    {
        if (isset($args[0]) && $args[0] instanceof PHPY_Class) {
            $args[0]->env->define((string)$args[1], isset($args[2]) ? $args[2] : null);
            return null;
        }
        if (isset($args[0]) && $args[0] instanceof PHPY_Object) {
            if ($this->propertySetIfAvailable($args[0], (string)$args[1], isset($args[2]) ? $args[2] : null)) return null;
            $args[0]->attrs[(string)$args[1]] = isset($args[2]) ? $args[2] : null;
            return null;
        }
        throw new PHPY_Error('TypeError: setattr() target must be object');
    }

    private function builtinDelAttr($args)
    {
        if (isset($args[0]) && $args[0] instanceof PHPY_Class) {
            $args[0]->env->delete((string)$args[1]);
            return null;
        }
        if (isset($args[0]) && $args[0] instanceof PHPY_Object) {
            unset($args[0]->attrs[(string)$args[1]]);
            return null;
        }
        throw new PHPY_Error('TypeError: delattr() target must be object');
    }

    private function builtinGetAttr($args)
    {
        $target = isset($args[0]) ? $args[0] : null;
        $name = isset($args[1]) ? (string)$args[1] : '';
        $primitiveAttr = $this->primitiveAttribute($target, $name);
        if ($primitiveAttr[0]) return $primitiveAttr[1];
        if (isset($args[0]) && $args[0] instanceof PHPY_Object) {
            if (array_key_exists($name, $args[0]->attrs)) return $args[0]->attrs[$name];
            if ($args[0]->classEnv !== null) {
                try {
                    $method = $args[0]->classEnv->get($name);
                    if ($method instanceof PHPY_Property) return $this->propertyGet($method, $args[0]);
                    if ($method instanceof PHPY_Function) return new PHPY_BoundMethod($args[0], $method);
                    return $method;
                } catch (PHPY_Error $e) {
                }
            }
            try {
                return $this->callObjectGetattr($args[0], $name);
            } catch (PHPY_Error $e) {
                if (!$this->isExceptionName($e, 'AttributeError')) throw $e;
            }
            if (array_key_exists(2, $args)) return $args[2];
        }
        throw new PHPY_Error('AttributeError');
    }

    private function installBuiltins()
    {
        $self = $this;
        $this->globals->define('NotImplemented', PHPY_Sentinel::notImplemented());
        foreach (array('Exception', 'NameError', 'UnboundLocalError', 'KeyError', 'IndexError', 'AttributeError', 'SyntaxError', 'TypeError', 'ValueError', 'RuntimeError', 'AssertionError', 'ZeroDivisionError', 'ImportError', 'StopIteration', 'SystemExit') as $exceptionName) {
            $this->globals->define($exceptionName, $exceptionName);
        }
        $this->installBuiltinCore($self);
        $this->installBuiltinText($self);
        $this->installBuiltinBridge($self);
        $this->installBuiltinFormatting($self);
        $this->installBuiltinBaseTypes($self);
        $this->installBuiltinCollections($self);
        $this->installBuiltinExecution($self);
    }
}

class PHPY
{
    private $interpreter;

    public function __construct()
    {
        $this->interpreter = new PHPY_Interpreter();
    }

    public function addPath($path)
    {
        $this->interpreter->addPath($path);
        return $this;
    }

    public function setAstCacheEnabled($enabled)
    {
        $this->interpreter->setAstCacheEnabled($enabled);
        return $this;
    }

    public function setAstCacheLimit($limit)
    {
        $this->interpreter->setAstCacheLimit($limit);
        return $this;
    }

    public function clearAstCache()
    {
        $this->interpreter->clearAstCache();
        return $this;
    }

    public function run($file)
    {
        return $this->interpreter->proxyWrap($this->interpreter->runFileModule($file));
    }

    public function exec($source)
    {
        return $this->interpreter->proxyWrap($this->interpreter->execSourceModule($source));
    }

    public function import($moduleName)
    {
        return $this->interpreter->proxyWrap($this->interpreter->importModule($moduleName));
    }
}

if (PHP_SAPI === 'cli' && realpath(isset($argv[0]) ? $argv[0] : '') === __FILE__) {
    if ($argc < 2) {
        fwrite(STDERR, "Usage: php phpy.php <script.py>\n");
        exit(1);
    }

    try {
        $phpy = new PHPY();
        $phpy->run($argv[1]);
    } catch (Exception $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
