--TEST--
PDO_duckdb: Test Fibers async offload
--EXTENSIONS--
pdo_duckdb
--FILE--
<?php

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t (x INTEGER, s VARCHAR)');
$db->exec("INSERT INTO t VALUES (1, 'one'), (2, 'two')");
$fiber = new Fiber(function () use ($db) {
    return $db->query('SELECT x, s FROM t ORDER BY x')->fetchAll(PDO::FETCH_KEY_PAIR);
});
$fiber->start();

var_dump($fiber->isSuspended());
while ($fiber->isSuspended()) {
    $fiber->resume();
}
var_dump($fiber->getReturn());

$start = microtime(true);
$fibers = [];
for ($i = 0; $i < 4; $i++) {
    $fibers[] = new Fiber(function () use ($i) {
        $db = new PDO('duckdb::memory:f1');
        $db->exec('SELECT sleep_ms(200)');
        return $i;
    });
    $fibers[$i]->start();
}
do {
    $pending = false;
    foreach ($fibers as $fiber) {
        if ($fiber->isSuspended()) {
            $fiber->resume();
            $pending = true;
        }
    }
} while ($pending);
var_dump(array_map(fn($fiber) => $fiber->getReturn(), $fibers));
$time = microtime(true) - $start;
if ($time > 0.4 && getenv('ZEND_DONT_UNLOAD_MODULES') !== '1') { // skip for valgrind
    var_dump($time);
}

$start = microtime(true);
$fibers = [];
$fibers[] = new Fiber(function () {
    $db = new PDO('duckdb::memory:f2', null, null, [PDO::DUCKDB_ATTR_UNBUFFERED => true]);
    return iterator_to_array($db->query('SELECT range, sleep_ms(250) FROM range(4)')->getIterator());
});
$fibers[0]->start();
$fibers[] = new Fiber(function () {
    $db = new PDO('duckdb::memory:f2', null, null, [PDO::DUCKDB_ATTR_UNBUFFERED => true]);
    return iterator_to_array($db->query('SELECT range, sleep_ms(250) FROM range(4)')->getIterator());
});
$fibers[1]->start();
do {
    $pending = false;
    foreach ($fibers as $fiber) {
        if ($fiber->isSuspended()) {
            $fiber->resume();
            $pending = true;
        }
    }
} while ($pending);
echo count($fibers[0]->getReturn()), PHP_EOL;
echo count($fibers[1]->getReturn()), PHP_EOL;
$time = microtime(true) - $start;
if ($time > 1.5 && getenv('ZEND_DONT_UNLOAD_MODULES') !== '1') { // skip for valgrind
    var_dump($time);
}

$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_UNBUFFERED => true]);
$fiber = new Fiber(function () use ($db) {
    return $db->query('SELECT range FROM range(3)')->fetchAll(PDO::FETCH_COLUMN);
});
$fiber->start();
while ($fiber->isSuspended()) {
    $fiber->resume();
}
var_dump($fiber->getReturn());

$start = microtime(true);
$db = new PDO('duckdb::memory:');
$fibers = [];
for ($i = 0; $i < 4; $i++) {
    $fibers[$i] = new Fiber(function () use ($db) {
        $db->exec('SELECT sleep_ms(100)');
    });
    $fibers[$i]->start();
}
do {
    $pending = false;
    foreach ($fibers as $fiber) {
        if ($fiber->isSuspended()) {
            $fiber->resume();
            $pending = true;
        }
    }
} while ($pending);
var_dump(microtime(true) - $start > 0.4);

$fibers = [];
for ($i = 0; $i < 8; $i++) {
    $fiber = new Fiber(function() use ($i): int {
        $db = new PDO('duckdb::memory:');
        $db->exec('select sleep_ms(1000)');
        return $i;
    });
    $fiber->start();
    $fibers[] = $fiber;
}

ini_set('memory_limit', '256M');
$fibers = [];
$db = new PDO('duckdb::memory:');
for ($i = 0; $i < 16; $i++) {
    $fiber = new Fiber(function() use ($i, $db): array {
        $statement = $db->prepare('select * from range(?::int, ?::int)');
        $statement->execute([$i, 300_000 - ($i * 2)]);
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    });
    $fiber->start();
    $fibers[] = $fiber;
}
do {
    $pending = false;
    foreach ($fibers as $fiber) {
        if ($fiber->isSuspended()) {
            $fiber->resume();
            $pending = true;
        }
    }
} while ($pending);
foreach ($fibers as $i => $fiber) {
    if ($fiber->getReturn() !== range($i, 300_000 - 1 - ($i * 2))) {
        echo 'Error';
    }
}

?>
--EXPECT--
bool(true)
array(2) {
  [1]=>
  string(3) "one"
  [2]=>
  string(3) "two"
}
array(4) {
  [0]=>
  int(0)
  [1]=>
  int(1)
  [2]=>
  int(2)
  [3]=>
  int(3)
}
4
4
array(3) {
  [0]=>
  int(0)
  [1]=>
  int(1)
  [2]=>
  int(2)
}
bool(true)
