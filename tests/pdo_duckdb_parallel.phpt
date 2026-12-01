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
