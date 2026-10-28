<?php
/*
 * @Author        : turbo 664120459@qq.com
 * @Date          : 2026-10-28 18:38:12
 * @LastEditors   : turbo 664120459@qq.com
 * @LastEditTime  : 2026-10-28 19:05:50
 * @FilePath      : /thinkphp5-framework/tests/compatibility.php
 * @Description   : 
 * 
 * Copyright (c) 2026 by ${git_name}, All Rights Reserved. 
 */
// Standalone regression checks: php tests/compatibility.php
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
spl_autoload_register(function ($class) {
    $file = dirname(__DIR__) . '/library/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

function expectSame($expected, $actual, $label)
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
}

think\Config::set(['default_filter' => '', 'url_param_type' => 0]);
think\App::$debug = false;

// Each IP scenario needs a separate process because Request::ip() caches statically.
if (isset($argv[1]) && $argv[1] === '--ip') {
    $_SERVER['REMOTE_ADDR'] = $argv[2];
    $expected = $argv[3];
    $numeric = filter_var($expected, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
        ? inet_pton($expected) : sprintf('%u', ip2long($expected));
    $first = (int) $argv[4];
    $request = think\Request::instance();
    expectSame($first ? $numeric : $expected, $request->ip($first, false), 'first IP format');
    expectSame($first ? $expected : $numeric, $request->ip(1 - $first, false), 'second IP format');
    exit(0);
}

foreach (['think\\model\\Pivot', 'think\\session\\driver\\Memcache', 'think\\session\\driver\\Memcached'] as $class) {
    expectSame(true, class_exists($class), 'class load ' . $class);
}

class CompatibilityAction
{
    public static function run($id)
    {
        return $id;
    }
}
expectSame(42, think\App::invokeMethod('CompatibilityAction::run', ['id' => 42]), 'static dispatch');
expectSame('ok', think\App::invokeFunction(function ($value) {
    return $value;
}, ['value' => 'ok']), 'untyped parameter');
expectSame(null, think\App::invokeFunction(function (?int $value = 1) {
    return $value;
}, ['value' => null]), 'explicit null');
expectSame(1, think\App::invokeFunction(function (?int $value = 1) {
    return $value;
}, ['unused' => true]), 'default parameter');
expectSame(think\Request::instance(), think\App::invokeFunction(function (think\Request $request) {
    return $request;
}, ['unused' => true]), 'class injection');
if (PHP_VERSION_ID >= 80000) {
    $union = eval('return function (int|string|null $value) { return $value; };');
    foreach ([42, 'ok', null] as $value) {
        expectSame($value, think\App::invokeFunction($union, ['value' => $value]), 'union parameter');
    }
}
if (PHP_VERSION_ID >= 80100) {
    $intersection = eval('return function (Countable&Iterator $value) { return $value; };');
    $value = new ArrayIterator([]);
    expectSame($value, think\App::invokeFunction($intersection, ['value' => $value]), 'intersection parameter');
}

$init = new ReflectionProperty(think\Session::class, 'init');
$init->setAccessible(true);
$init->setValue(null, true);
foreach ([0, false, '', [], null, 'value'] as $value) {
    foreach (['', 'prefix'] as $prefix) {
        $_SESSION = [];
        think\Session::set('group.key', $value, $prefix);
        expectSame($value, think\Session::pull('group.key', $prefix), 'session pull');
        expectSame(false, think\Session::has('group.key', $prefix), 'session deletion');
    }
}
expectSame(null, think\Session::pull('missing'), 'missing session');

foreach ([['192.0.2.1', '192.0.2.1'], ['0.0.0.0', '0.0.0.0'], ['2001:db8::1', '2001:db8::1'], ['[2001:db8::1]', '2001:db8::1'], ['[2001:db8::1]:8080', '2001:db8::1'], ['invalid', '0.0.0.0'], ['240e:423:f00:42:acb0:d856:7255:8b59', '240e:423:f00:42:acb0:d856:7255:8b59']] as $case) {
    foreach ([0, 1] as $first) {
        $process = proc_open([PHP_BINARY, __FILE__, '--ip', $case[0], $case[1], (string) $first], [STDIN, STDOUT, STDERR], $pipes);
        expectSame(0, proc_close($process), 'IP scenario ' . $case[0]);
    }
}
echo "Compatibility regression checks passed on PHP " . PHP_VERSION . "\n";
