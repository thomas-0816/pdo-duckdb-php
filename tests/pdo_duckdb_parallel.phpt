--TEST--
PDO_duckdb: Test parallel
--EXTENSIONS--
pdo_duckdb
parallel
--FILE--
<?php

$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['threads' => 1]]);
$db->exec("CREATE TABLE t (i INTEGER, v VARCHAR)");
$statement = $db->prepare("INSERT INTO t VALUES (?, ?)");
$statement->execute([1, 'hello']);
unset($db);

$start = microtime(true);
$runtimes = [];
for ($i = 0; $i < 8; $i++) {
    $runtimes[] = new parallel\Runtime();
}
$futures = [];
for ($i = 0; $i < 8; $i++) {
    $futures[] = $runtimes[$i]->run(function() use ($i) {
        $db = new PDO('duckdb::memory:');
        $db->exec('select sleep_ms(1000)');
        return $i;
    });
}
foreach ($futures as $future) {
    var_dump($future->value());
}
echo floor(microtime(true) - $start), PHP_EOL;

?>
--EXPECTF--
int(0)
int(1)
int(2)
int(3)
int(4)
int(5)
int(6)
int(7)
1
