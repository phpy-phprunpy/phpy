<?php
require dirname(__FILE__) . '/phpy/phpy.php';

$phpy = new PHPY();

// 1. Run a Python file by path. You can also run it directly:
//    php phpy/phpy.php app/test.py
echo "1. app/test.py output:" . PHP_EOL;
$phpy->run(dirname(__FILE__) . '/app/test.py');
echo PHP_EOL;

// 2. Directly execute a Python class, then call its add method from PHP.
$source = <<<PY
class Calculator:
    def add(self, a, b):
        return a + b
PY;

$main = $phpy->exec($source);

$calculator = $main->Calculator();
$addResult = $calculator->add(12, 30);

echo "2. Calculator.add(12, 30) = " . $addResult . PHP_EOL;

// 3. Import a Python file from app/ and return phpinfo() output.
$phpy->addPath(dirname(__FILE__) . '/app');
$appDemo = $phpy->import('phpinfo_demo');
$phpinfo = $appDemo->get_phpinfo();

echo "3. app/phpinfo_demo.py returned phpinfo length = " . strlen($phpinfo) . PHP_EOL;
echo PHP_EOL;
echo $phpinfo;
