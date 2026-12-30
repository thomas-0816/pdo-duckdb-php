--TEST--
PDO_duckdb: Test parallel
--EXTENSIONS--
pdo_duckdb
parallel
--FILE--
<?php

$start = microtime(true);
$futures = [
    parallel\run(function() {
        $db = new PDO('duckdb::memory:');
        $db->exec('select sleep_ms(1000)');
        return null;
    }),
    parallel\run(function() {
        $db = new PDO('duckdb::memory:');
        $db->exec('select sleep_ms(1000)');
        return null;
    }),
];
var_dump($futures[0]->value());
var_dump($futures[1]->value());
echo floor(microtime(true) - $start), PHP_EOL;

$start = microtime(true);
$futures = [];
for ($i = 0; $i < 8; $i++) {
    $futures[] = (new parallel\Runtime())->run(function() use ($i) {
        $db = new PDO('duckdb::memory:');
        $db->exec('select sleep_ms(1000)');
        return $i;
    });
}
foreach ($futures as $future) {
    var_dump($future->value());
}
echo floor(microtime(true) - $start), PHP_EOL;


$db = new PDO('duckdb::memory:label');
$db->exec("CREATE TABLE t (i INTEGER, v VARCHAR)");

$futures = [];
for ($i = 0; $i < 8; $i++) {
    $futures[] = (new parallel\Runtime())->run(function() use ($i) {
        $db = new PDO('duckdb::memory:label');
        $statement = $db->prepare("INSERT INTO t VALUES (?, ?)");
        $statement->execute([$i, 'hello']);
        return $i;
    });
}
foreach ($futures as $future) {
    var_dump($future->value());
}
var_dump($db->query("select * from t order by i")->fetchAll(PDO::FETCH_COLUMN));


$parquet = sys_get_temp_dir() . '/pdo_duckdb_read_write_race_' . microtime(true) . '.parquet';
$db = new PDO('duckdb::memory:');
$db->exec("COPY (SELECT 0 AS id, 0 AS version) TO '{$parquet}' (FORMAT parquet)");
$writer = new parallel\Runtime();
$future = $writer->run(function ($parquet) {
    $db = new PDO('duckdb::memory:');
    for ($i = 1; ; $i++) {
        $db->exec("COPY (SELECT range AS id, {$i} AS version FROM range({$i})) TO '{$parquet}' (FORMAT parquet)");
    }
}, [$parquet]);
$deadline = microtime(true) + 10;
for ($reads = 1; microtime(true) < $deadline; $reads++) {
    try {
        $db->query("SELECT * FROM read_parquet('{$parquet}')")->fetchAll(PDO::FETCH_NUM);
    } catch (Throwable $e) {
        echo sprintf("reader broke after %s reads: %s: %s\n", $reads, get_class($e), $e->getMessage());
        break;
    }
}
$future->cancel();
$writer->close();
@unlink($parquet);
if (microtime(true) >= $deadline) {
    echo 'reader did not break within timeout', PHP_EOL;
}
echo 'finished.', PHP_EOL;

$start = microtime(true);
$futures = [
    parallel\run(function() {
        for ($i = 0; $i < 2; $i++) {
            $fibers[] = new Fiber(function () {
                $db = new PDO('duckdb::memory:p1');
                $db->exec('SELECT sleep_ms(150)');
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
    }),
    parallel\run(function() {
        for ($i = 0; $i < 2; $i++) {
            $fibers[] = new Fiber(function () {
                $db = new PDO('duckdb::memory:p1');
                $db->exec('SELECT sleep_ms(150)');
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
    }),
];
$futures[0]->value();
$futures[1]->value();
$time = microtime(true) - $start;
if ($time > 0.2 && empty(getenv('ASAN_OPTIONS')) && empty(getenv('TSAN_OPTIONS'))) {
    var_dump($time);
}

?>
--EXPECTF--
NULL
NULL
1
int(0)
int(1)
int(2)
int(3)
int(4)
int(5)
int(6)
int(7)
1
int(0)
int(1)
int(2)
int(3)
int(4)
int(5)
int(6)
int(7)
array(8) {
  [0]=>
  int(0)
  [1]=>
  int(1)
  [2]=>
  int(2)
  [3]=>
  int(3)
  [4]=>
  int(4)
  [5]=>
  int(5)
  [6]=>
  int(6)
  [7]=>
  int(7)
}
reader broke after %d reads: PDOException: SQLSTATE[HY000]: Invalid Error: TProtocolException: Invalid data
finished.
