--TEST--
PDO_duckdb: Test query
--EXTENSIONS--
pdo_duckdb
--FILE--
<?php

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (i INTEGER, b BIGINT, d DECIMAL(10, 2), v VARCHAR, t TUPLE(integer, string), j JSON)");
$statement = $db->prepare("INSERT INTO t VALUES (?, ?, ?, ?, ?, ?)");
$statement->execute([1, 9223372036854775807, 3.141511313212312312, 'hello', "(1, 'a')", [1, 2]]);

var_dump($db->lastInsertId());

$statement = $db->query("SELECT * FROM t", PDO::FETCH_ASSOC);
while ($row = $statement->fetch()) { var_dump($row); }

$statement = $db->query("SELECT * FROM t", PDO::FETCH_ASSOC);
foreach ($statement->getIterator() as $row) {
    var_dump($row);
}

$statement = $db->query('SELECT * FROM t');
var_dump($statement->getColumnMeta(0));
var_dump($statement->getColumnMeta(1));
var_dump($statement->getColumnMeta(2));
var_dump($statement->getColumnMeta(3));
var_dump($statement->getColumnMeta(4));
var_dump($statement->getColumnMeta(5));
var_dump($statement->getColumnMeta(6));
var_dump($statement->columnCount());
$statement->closeCursor();
var_dump($statement->getColumnMeta(0));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare("INSERT INTO t VALUES (?, ?, ?, ?, ?)");
$statement->execute([1, 2, 9223372036854775807, 3.141511313212312312, 'hello']);
$statement = $db->prepare("UPDATE t SET n = ?, i = ?, b = ?, d = ?, v = ?");
$statement->execute([2, 3, 4, 5.67, 'world']);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));


$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES ($2, $1, $3, $5, $4)');
$statement->execute([2, 1, 9223372036854775807, 'hello', 3.141511313212312312]);
$statement->execute([null, null, null, null, null]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->execute(['bb' => 2, 'aa' => 1, 'cc' => 9223372036854775807, 'ee' => 'hello', 'dd' => 3.141511313212312312]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->execute([':bb' => 2, ':aa' => 1, ':cc' => 9223372036854775807, ':ee' => 'hello', ':dd' => 3.141511313212312312]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
try {
    $statement->execute(['bb' => 2, 'aa' => 1]);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i UINTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->bindValue('aa', null, PDO::PARAM_NULL);
$statement->bindValue('bb', 201, PDO::PARAM_INT);
$statement->bindValue('cc', 300, PDO::PARAM_INT);
$statement->bindValue('dd', 42.21, PDO::PARAM_STR);
$statement->bindValue('ee', 'test', PDO::PARAM_STR);
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES (?, ?, ?, ?, ?)');
$statement->bindValue(1, '', PDO::PARAM_NULL);
$statement->bindValue(2, '202', PDO::PARAM_INT);
$statement->bindValue(3, 300);
$statement->bindValue(4, 42.21, PDO::PARAM_INT);
$statement->bindValue(5, 'test', PDO::PARAM_LOB);
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->bindValue('aa', null);
$statement->bindValue('bb', 203);
$statement->bindValue('cc', 300);
$statement->bindValue('dd', 42.21);
$statement->bindValue('ee', 'test');
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->bindValue(':aa', null);
$statement->bindValue(':bb', 204);
$statement->bindValue(':cc', 300);
$statement->bindValue(':dd', 42.21);
$statement->bindValue(':ee', 'test');
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES ($aa, $bb, $cc, $dd, $ee)');
$statement->bindValue('aa', null);
$statement->bindValue('bb', 205);
$statement->bindValue('cc', 300);
$statement->bindValue('dd', 42.21);
$statement->bindValue('ee', 'test');
$statement->execute();
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$statement = $db->prepare('INSERT INTO t VALUES (:aa, :bb, :cc, :dd, :ee)');
$statement->bindValue('aa', null);
$statement->bindValue('bb', 203);
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$statement = $db->prepare('INSERT INTO t VALUES (?, ?, ?, ?, ?)');
$statement->bindValue(1, null);
$statement->bindValue(2, 203);
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t1 (i INTEGER)');
$statement = $db->query("INSERT INTO t1 SELECT 42 RETURNING *");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$count = 0;
$db = new PDO('duckdb::memory:');
$db->setAttribute(PDO::DUCKDB_ATTR_UNBUFFERED, false);
var_dump($db->getAttribute(PDO::DUCKDB_ATTR_UNBUFFERED));
foreach ($db->query("SELECT range::INTEGER AS n FROM range(10000) ORDER BY n") as $row) {
    $count++;
}
$db->setAttribute(PDO::DUCKDB_ATTR_UNBUFFERED, true);
var_dump($db->getAttribute(PDO::DUCKDB_ATTR_UNBUFFERED));
foreach ($db->query("SELECT range::INTEGER AS n FROM range(10000) ORDER BY n") as $row) {
    $count++;
}
echo $count . PHP_EOL;
var_dump($db->query("SELECT 42")->fetchColumn());

$db = new PDO('duckdb::memory:');
$statement = $db->query("SELECT 1\0 as a, 'te\0st' as b");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$db->exec("CREATE TABLE t (v VARCHAR)");
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->execute(["he\0llo"]);
$statement = $db->prepare('INSERT INTO t VALUES (:aa)');
$statement->bindValue('aa', "he\0llo", PDO::PARAM_STR);
$statement->execute();
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->bindValue(1, "he\0llo");
$statement->execute();
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->bindValue(1, "he\0llo", PDO::PARAM_STR);
$statement->execute();
$statement = $db->query("SELECT * FROM t");
echo json_encode($statement->fetchAll(PDO::FETCH_COLUMN)), PHP_EOL;

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES ($aa, $bb, $cc, $dd, $ee)');
$statement->execute(['bb' => 2, 'aa' => 1, 'cc' => 9223372036854775807, 'ee' => 'hello', 'dd' => 3.141511313212312312]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, i INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$statement = $db->prepare('INSERT INTO t VALUES ($aa, $bb, $cc, $dd, $ee)');
$statement->execute(['$bb' => 2, '$aa' => 1, '$cc' => 9223372036854775807, '$ee' => '$hello', '$dd' => 3.141511313212312312]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (v VARCHAR[])");
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->execute([['hello', 'world']]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$s = new stdClass();
$s->foo = 'bar';
$s->hello = 'world';
$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (j JSON)");
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->execute([$s]);
$statement->bindValue(1, ['foo', 'bar'], PDO::PARAM_LOB);
$statement->execute();
$statement->bindValue(1, $s, PDO::PARAM_LOB);
$statement->execute();
$statement->execute([json_encode($s)]);
$statement->execute([json_encode(['foo', 'bar'])]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (b BIGINT NULL)");
$statement = $db->prepare('INSERT INTO t VALUES (:bb)');
$statement->bindValue('bb', 9223372036854775807, PDO::PARAM_INT);
$statement->execute();
$statement = $db->query("SELECT * FROM t");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$statement = $db->query("SELECT null as n, 42 as i, 42.21 as d, ['a', 'b']::varchar[] as v, '{\"a\": \"b\"}'::json as j");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec('CREATE SEQUENCE t1_seq');
$db->exec("CREATE TABLE t1 (i INTEGER PRIMARY KEY DEFAULT nextval('t1_seq'), v VARCHAR)");
var_dump($db->query("INSERT INTO t1 (v) VALUES ('a') RETURNING *")->fetchAll(PDO::FETCH_ASSOC));
var_dump($db->query("INSERT INTO t1 (v) VALUES ('b') RETURNING *")->fetchAll(PDO::FETCH_ASSOC));
$statement = $db->query("SELECT * FROM t1");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$duckDb = new PDO('duckdb::memory:');
$duckDb->exec("CREATE TABLE table1 (v VARCHAR)");
$statement = $duckDb->prepare("INSERT INTO table1 VALUES (?)");
$statement->execute(['foo']);
$statement->execute(['bar']);
$statement = $duckDb->query("UPDATE table1 SET v = 'asd' WHERE v = 'foo'");
var_dump($statement->rowCount());

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t1 (v1 varchar, v2 varchar)");
$statement = $db->prepare("INSERT INTO t1 VALUES (?, ?)");
$statement->bindValue(1, 'foo1' . chr(0) . '2', PDO::PARAM_STR);
$statement->bindValue(2, 'foo2' . chr(0) . '2', PDO::PARAM_STR);
$statement->execute();
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
$statement->bindValue(1, 'foo1' . chr(0) . '2', PDO::PARAM_STR);
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
try {
    $statement->execute(['a']);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
$statement->execute(['b', 'c']);
$statement->execute(['foo1' . chr(0) . '3', 'foo1' . chr(0) . '4']);
$statement = $db->query("SELECT * FROM t1");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t1 (v1 varchar)');
$db->exec("INSERT INTO t1 VALUES ('a" . chr(0) . "b')");
$statement = $db->query("SELECT * FROM t1");
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t1 (v1 int, v2 int, v3 int)");
$statement = $db->prepare("INSERT INTO t1 VALUES (?, ?, ?)");
$statement->bindValue(1, 'foo1', PDO::PARAM_STR);
$statement->bindValue(2, 'foo2', PDO::PARAM_STR);
$statement->bindValue(3, 'foo3', PDO::PARAM_STR);
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
$statement->bindValue(1, 'foo1', PDO::PARAM_STR);
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

class Foo {
    public int $i;
    public string $s;
}
$foo = new Foo();
$foo->i = 42;
$foo->s = 'Foo Bar';
$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (j JSON)");
$statement = $db->prepare("INSERT INTO t VALUES (?)");
$statement->execute([$foo]);
$statement->bindValue(1, $foo, PDO::PARAM_LOB);
$statement->execute();
$statement->execute([json_encode($foo)]);
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t (b BLOB)');
$stream = fopen('php://memory', 'r+');
fwrite($stream, "\xAA\xAB\xAC");
rewind($stream);
$statement = $db->prepare('INSERT INTO t VALUES (?)');
$statement->bindValue(1, $stream, PDO::PARAM_LOB);
$statement->execute();
fclose($stream);
var_dump($db->query('SELECT * FROM t')->fetchColumn());

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t (b BLOB)');
$stream = fopen('php://memory', 'r');
$statement = $db->prepare('INSERT INTO t VALUES (?)');
$statement->bindValue(1, $stream, PDO::PARAM_LOB);
$statement->execute();
fclose($stream);
var_dump($db->query('SELECT * FROM t')->fetchColumn());

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE t (n INTEGER NULL, b BIGINT NULL, d DECIMAL(10, 2) NULL, v VARCHAR NULL)");
$n = 1; $b = 9223372036854775807; $d = 3.14; $v = 'hello';
$n_ref = &$n; $b_ref = &$b; $d_ref = &$d; $v_ref = &$v;
$statement = $db->prepare('INSERT INTO t VALUES (:n, :b, :d, :v)');
$statement->bindValue('n', $n_ref);
$statement->bindValue('b', $b_ref);
$statement->bindValue('d', $d_ref);
$statement->bindValue('v', $v_ref);
$statement->execute();
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));


$db = new PDO('duckdb::memory:');
$db->exec('create table t1 (i1 integer, v1 varchar)');
$db->exec("insert into t1 values (1, 'foo'), (2, 'bar')");

$i1 = $v1 = false;
$statement = $db->prepare('SELECT * FROM t1');
$statement->execute();
$statement->bindColumn(1, $i1);
$statement->bindColumn(2, $v1);
while ($statement->fetch(PDO::FETCH_BOUND)) {
    var_dump([$i1, $v1]);
}

$i1 = $v1 = false;
$statement = $db->prepare('SELECT * FROM t1');
$statement->execute();
$statement->bindColumn('i1', $i1);
$statement->bindColumn('v1', $v1);
while ($statement->fetch(PDO::FETCH_BOUND)) {
    var_dump([$i1, $v1]);
}

$object = new stdClass();
$object->myself = $object; // Circular reference

$statement = $db->prepare('SELECT ?');
try {
    $statement->execute([$object]);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

try {
    $statement->bindValue(1, $object, PDO::PARAM_LOB);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
try {
    $statement->bindParam(1, $object, PDO::PARAM_LOB);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$statement = $db->prepare('SELECT :foo');
try {
    $statement->bindValue('foo', $object, PDO::PARAM_LOB);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$object = new stdClass();
$object->key = 'value';
$statement = $db->prepare('SELECT ?::json, ?::json, ?::json');
$statement->bindValue(1, ['a', 1]);
$statement->bindValue(2, ['key' => 'value']);
$statement->bindValue(3, $object);
$statement->execute();
var_dump($statement->fetch(PDO::FETCH_ASSOC));

$statement = $db->prepare('SELECT :data::json, :object::json');
$statement->bindValue('data', ['key' => 'value']);
$statement->bindValue('object', $object);
$statement->execute();
var_dump($statement->fetch(PDO::FETCH_ASSOC));

$value = ['a', 1];
$object = new stdClass();
$object->key = 'value';
$statement = $db->prepare('SELECT ?::json, ?::json');
$statement->bindParam(1, $value, PDO::PARAM_LOB);
$statement->bindParam(2, $object);
$statement->execute();
var_dump($statement->fetch(PDO::FETCH_ASSOC));

try {
    $recursive = [1];
    $recursive[] = &$recursive;
    $db->prepare('SELECT ?')->bindValue(1, $recursive);
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}

try {
    $db = new PDO('duckdb::memory:');
    $statement = $db->prepare('SELECT :value');
    $statement->execute(['value' => 42]);
    $statement->fetchColumn();
    $statement->execute(['invalid' => 'x']);
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}
try {
    $db = new PDO('duckdb::memory:');
    $statement = $db->prepare('SELECT $value');
    $statement->execute(['value' => 42]);
    $statement->fetchColumn();
    $statement->execute(['invalid' => 'x']);
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}

$statement = $db->prepare('SELECT ?');
try {
    $statement->execute([-1 => 'aa']);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$statement = $db->prepare('SELECT ?');
try {
    $statement->bindValue(-1, 'aa');
} catch (Throwable $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_UNBUFFERED => true]);

$statement = $db->query('SELECT i FROM range(2500) t(i)');
$statement->fetchColumn();
$statement->closeCursor();
var_dump($db->query('SELECT 42')->fetchColumn());

$statement = $db->query('SELECT i FROM range(2500) t(i)');
$statement->fetchColumn();
try {
    $db->query('SELECT 42')->fetchColumn();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_UNBUFFERED => true]);
try {
    $db->query('SELECT i::TINYINT FROM range(1000) as t(i)')->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

$invalid = $db->prepare('SELECT ?::integer, ?::integer, ?::integer');
$invalid->execute([42, 'invalid', '42foo']);
try {
    $invalid->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}

ini_set('memory_limit', '4M');
$db = new PDO('duckdb::memory:');

$i = 0;
foreach ($db->query("SELECT * FROM generate_series(1_000_000)", PDO::FETCH_NUM) as $row) {
    $i += $row[0];
}
var_dump($i);

$i = 0;
$statement = $db->query("SELECT * FROM generate_series(1_000_000)");
while ($row = $statement->fetch()) {
    $i += $row[0];
}
var_dump($i);

$statement = $db->prepare('SELECT ?::integer');
try {
    $statement->execute();
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
$statement->execute([42]);
var_dump($statement->fetchColumn());
$statement->execute([43]);
var_dump($statement->fetchColumn());

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t (bool1 BOOLEAN, bool2 BOOLEAN)');
$statement = $db->prepare('INSERT INTO t VALUES (?, ?)');
$statement->bindValue(1, true, PDO::PARAM_BOOL);
$statement->bindValue(2, false, PDO::PARAM_BOOL);
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES (?, ?)');
$statement->bindValue(1, 4, PDO::PARAM_INT);
$statement->bindValue(2, '0', PDO::PARAM_BOOL);
$statement->execute();
$statement = $db->prepare('INSERT INTO t VALUES (?, ?)');
$statement->bindValue(1, '1', PDO::PARAM_BOOL);
$statement->bindValue(2, '', PDO::PARAM_BOOL);
$statement->execute();
var_dump($db->query('SELECT * FROM t')->fetchAll(PDO::FETCH_ASSOC));

$statement = $db->prepare('SELECT ?::VARCHAR');
$statement->bindValue(1, "\xFF", PDO::PARAM_STR); // invalid utf-8
try {
    $statement->execute();
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}
$statement = $db->prepare('SELECT :value::VARCHAR');
$statement->bindValue('value', "\xFF", PDO::PARAM_STR);
try {
    $statement->execute();
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}
$statement = $db->prepare('SELECT ?::INTEGER');
$statement->bindValue(2, 42);
try {
    $statement->execute();
} catch (Exception $e) {
    echo 'Caught: ', $e->getMessage(), PHP_EOL;
}

$db = new PDO('duckdb::memory:');
$statement = $db->query('SELECT 42');
var_dump($statement->fetchAll(PDO::FETCH_COLUMN));
var_dump($statement->fetchAll(PDO::FETCH_COLUMN));
$statement = $db->query('SELECT 43');
var_dump($statement->fetchColumn());
var_dump($statement->fetch()); // false

$statement = $db->query('SELECT 42 AS a');
$row = $statement->fetch(PDO::FETCH_LAZY);
var_dump($row->a);
var_dump($statement->fetch());
var_dump($row->a);

/* Re-executing after a fetch drops the previous result set and loaded
 * chunk. PHP <= 8.3 leaves the cleanup to the driver; newer PDO versions
 * call the cursor closer first. */
$statement = $db->prepare('SELECT 42');
var_dump($statement->execute());
var_dump($statement->fetchColumn());
var_dump($statement->execute());
var_dump($statement->fetchColumn());

$db->exec('SET VARIABLE foo=42');
$statement = $db->prepare('SELECT $foo as a, :foo as b, $bar::integer as c, :bar::integer as d');
$statement->execute(['bar' => 21]);
echo json_encode($statement->fetch(PDO::FETCH_ASSOC)), PHP_EOL;
$statement = $db->prepare('SELECT $foo as a, :foo as b');
$statement->execute(['foo' => 21]);
echo json_encode($statement->fetch(PDO::FETCH_ASSOC)), PHP_EOL;
$statement = $db->prepare('SELECT $foo as a, :foo as b');
$statement->execute();
echo json_encode($statement->fetch(PDO::FETCH_ASSOC)), PHP_EOL;

class Person
{
    public string $name;
    public array $numbers;
    public array $categories;
}

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t1 (name varchar, numbers integer[], categories varchar[])');
$db->exec("INSERT INTO t1 VALUES ('foo', [42, 21], ['bar', 'baz'])");
$statement = $db->query('SELECT * FROM t1');
var_dump($statement->fetchObject(Person::class));

unset($recursive);
gc_collect_cycles();

?>
--EXPECTF--
string(1) "0"
array(6) {
  ["i"]=>
  int(1)
  ["b"]=>
  int(9223372036854775807)
  ["d"]=>
  float(3.14)
  ["v"]=>
  string(5) "hello"
  ["t"]=>
  array(2) {
    [0]=>
    int(1)
    [1]=>
    string(1) "a"
  }
  ["j"]=>
  array(2) {
    [0]=>
    int(1)
    [1]=>
    int(2)
  }
}
array(6) {
  ["i"]=>
  int(1)
  ["b"]=>
  int(9223372036854775807)
  ["d"]=>
  float(3.14)
  ["v"]=>
  string(5) "hello"
  ["t"]=>
  array(2) {
    [0]=>
    int(1)
    [1]=>
    string(1) "a"
  }
  ["j"]=>
  array(2) {
    [0]=>
    int(1)
    [1]=>
    int(2)
  }
}
array(7) {
  ["native_type"]=>
  string(7) "integer"
  ["pdo_type"]=>
  int(1)
  ["duckdb:decl_type"]=>
  string(7) "INTEGER"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "i"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(7) {
  ["native_type"]=>
  string(6) "bigint"
  ["pdo_type"]=>
  int(1)
  ["duckdb:decl_type"]=>
  string(6) "BIGINT"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "b"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(7) {
  ["native_type"]=>
  string(7) "decimal"
  ["pdo_type"]=>
  int(2)
  ["duckdb:decl_type"]=>
  string(13) "DECIMAL(10,2)"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "d"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(7) {
  ["native_type"]=>
  string(7) "varchar"
  ["pdo_type"]=>
  int(2)
  ["duckdb:decl_type"]=>
  string(7) "VARCHAR"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "v"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(7) {
  ["native_type"]=>
  string(6) "struct"
  ["pdo_type"]=>
  int(3)
  ["duckdb:decl_type"]=>
  string(23) "TUPLE(INTEGER, VARCHAR)"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "t"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(7) {
  ["native_type"]=>
  string(4) "json"
  ["pdo_type"]=>
  int(3)
  ["duckdb:decl_type"]=>
  string(4) "JSON"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "j"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
bool(false)
int(6)
bool(false)
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    int(2)
    ["i"]=>
    int(3)
    ["b"]=>
    int(4)
    ["d"]=>
    float(5.67)
    ["v"]=>
    string(5) "world"
  }
}
array(2) {
  [0]=>
  array(5) {
    ["n"]=>
    int(1)
    ["i"]=>
    int(2)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(5) "hello"
  }
  [1]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    NULL
    ["b"]=>
    NULL
    ["d"]=>
    NULL
    ["v"]=>
    NULL
  }
}
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    int(1)
    ["i"]=>
    int(2)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(5) "hello"
  }
}
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    int(1)
    ["i"]=>
    int(2)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(5) "hello"
  }
}
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: cc, dd, ee
array(5) {
  [0]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    int(201)
    ["b"]=>
    int(300)
    ["d"]=>
    float(42.21)
    ["v"]=>
    string(4) "test"
  }
  [1]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    int(202)
    ["b"]=>
    int(300)
    ["d"]=>
    float(42.21)
    ["v"]=>
    string(4) "test"
  }
  [2]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    int(203)
    ["b"]=>
    int(300)
    ["d"]=>
    float(42.21)
    ["v"]=>
    string(4) "test"
  }
  [3]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    int(204)
    ["b"]=>
    int(300)
    ["d"]=>
    float(42.21)
    ["v"]=>
    string(4) "test"
  }
  [4]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    int(205)
    ["b"]=>
    int(300)
    ["d"]=>
    float(42.21)
    ["v"]=>
    string(4) "test"
  }
}
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: cc, dd, ee
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 3, 4, 5
array(1) {
  [0]=>
  array(1) {
    ["i"]=>
    int(42)
  }
}
bool(false)
bool(true)
20000
int(42)
array(1) {
  [0]=>
  array(2) {
    ["a"]=>
    int(1)
    ["b"]=>
    string(4) "test"
  }
}
["he\u0000llo","he\u0000llo","he\u0000llo","he\u0000llo"]
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    int(1)
    ["i"]=>
    int(2)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(5) "hello"
  }
}
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    int(1)
    ["i"]=>
    int(2)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(6) "$hello"
  }
}
array(1) {
  [0]=>
  array(1) {
    ["v"]=>
    array(2) {
      [0]=>
      string(5) "hello"
      [1]=>
      string(5) "world"
    }
  }
}
array(5) {
  [0]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["foo"]=>
      string(3) "bar"
      ["hello"]=>
      string(5) "world"
    }
  }
  [1]=>
  array(1) {
    ["j"]=>
    array(2) {
      [0]=>
      string(3) "foo"
      [1]=>
      string(3) "bar"
    }
  }
  [2]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["foo"]=>
      string(3) "bar"
      ["hello"]=>
      string(5) "world"
    }
  }
  [3]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["foo"]=>
      string(3) "bar"
      ["hello"]=>
      string(5) "world"
    }
  }
  [4]=>
  array(1) {
    ["j"]=>
    array(2) {
      [0]=>
      string(3) "foo"
      [1]=>
      string(3) "bar"
    }
  }
}
array(1) {
  [0]=>
  array(1) {
    ["b"]=>
    int(9223372036854775807)
  }
}
array(1) {
  [0]=>
  array(5) {
    ["n"]=>
    NULL
    ["i"]=>
    string(2) "42"
    ["d"]=>
    string(5) "42.21"
    ["v"]=>
    string(9) "["a","b"]"
    ["j"]=>
    string(9) "{"a":"b"}"
  }
}
array(1) {
  [0]=>
  array(2) {
    ["i"]=>
    int(1)
    ["v"]=>
    string(1) "a"
  }
}
array(1) {
  [0]=>
  array(2) {
    ["i"]=>
    int(2)
    ["v"]=>
    string(1) "b"
  }
}
array(2) {
  [0]=>
  array(2) {
    ["i"]=>
    int(1)
    ["v"]=>
    string(1) "a"
  }
  [1]=>
  array(2) {
    ["i"]=>
    int(2)
    ["v"]=>
    string(1) "b"
  }
}
int(1)
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 1, 2
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 2
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 2
array(3) {
  [0]=>
  array(2) {
    ["v1"]=>
    string(6) "foo1%s2"
    ["v2"]=>
    string(6) "foo2%s2"
  }
  [1]=>
  array(2) {
    ["v1"]=>
    string(1) "b"
    ["v2"]=>
    string(1) "c"
  }
  [2]=>
  array(2) {
    ["v1"]=>
    string(6) "foo1%s3"
    ["v2"]=>
    string(6) "foo1%s4"
  }
}
array(1) {
  [0]=>
  array(1) {
    ["v1"]=>
    string(2) "ab"
  }
}
Caught: SQLSTATE[HY000]: Conversion Error: Could not convert string 'foo1' to INT32

LINE 1: INSERT INTO t1 VALUES (?, ?, ?)
                               ^
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 2, 3
array(3) {
  [0]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["i"]=>
      int(42)
      ["s"]=>
      string(7) "Foo Bar"
    }
  }
  [1]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["i"]=>
      int(42)
      ["s"]=>
      string(7) "Foo Bar"
    }
  }
  [2]=>
  array(1) {
    ["j"]=>
    array(2) {
      ["i"]=>
      int(42)
      ["s"]=>
      string(7) "Foo Bar"
    }
  }
}
string(3) "%s"
string(0) ""
array(1) {
  [0]=>
  array(4) {
    ["n"]=>
    int(1)
    ["b"]=>
    int(9223372036854775807)
    ["d"]=>
    float(3.14)
    ["v"]=>
    string(5) "hello"
  }
}
array(2) {
  [0]=>
  string(1) "1"
  [1]=>
  string(3) "foo"
}
array(2) {
  [0]=>
  string(1) "2"
  [1]=>
  string(3) "bar"
}
array(2) {
  [0]=>
  string(1) "1"
  [1]=>
  string(3) "foo"
}
array(2) {
  [0]=>
  string(1) "2"
  [1]=>
  string(3) "bar"
}
Caught: SQLSTATE[HY000]: could not encode parameter 1 as JSON
Caught: SQLSTATE[HY000]: could not encode parameter as JSON
Caught: SQLSTATE[HY000]: could not encode parameter as JSON
Caught: SQLSTATE[HY000]: could not encode parameter as JSON
array(3) {
  ["CAST($1 AS "json")"]=>
  array(2) {
    [0]=>
    string(1) "a"
    [1]=>
    int(1)
  }
  ["CAST($2 AS "json")"]=>
  array(1) {
    ["key"]=>
    string(5) "value"
  }
  ["CAST($3 AS "json")"]=>
  array(1) {
    ["key"]=>
    string(5) "value"
  }
}
array(2) {
  ["CAST($data AS "json")"]=>
  array(1) {
    ["key"]=>
    string(5) "value"
  }
  ["CAST($object AS "json")"]=>
  array(1) {
    ["key"]=>
    string(5) "value"
  }
}
array(2) {
  ["CAST($1 AS "json")"]=>
  array(2) {
    [0]=>
    string(1) "a"
    [1]=>
    int(1)
  }
  ["CAST($2 AS "json")"]=>
  array(1) {
    ["key"]=>
    string(5) "value"
  }
}
Caught: SQLSTATE[HY000]: could not encode parameter as JSON
Caught: SQLSTATE[HY000]: could not resolve named parameter ':invalid'
Caught: SQLSTATE[HY000]: could not resolve named parameter ':invalid'
Caught: SQLSTATE[HY000]: invalid parameter index -1
Caught: PDOStatement::bindValue(): Argument #1 ($param) must be greater than or equal to 1
int(42)
Caught: SQLSTATE[HY000]: Resource In Use Error: connection has an open result; drain or destroy it before starting a new query
Caught: SQLSTATE[HY000]: Conversion Error: Type INT64 with value 128 can't be cast because the value is out of range for the destination type INT8 when casting from source column i

LINE 1: SELECT i::TINYINT FROM range(1000) as t(i)
                ^^^^^^^^^
Caught: SQLSTATE[HY000]: Conversion Error: Could not convert string 'invalid' to INT32

LINE 1: SELECT ?::integer, ?::integer, ?::integer
                            ^^^^^^^^^
int(500000500000)
int(500000500000)
Caught: SQLSTATE[HY000]: Invalid Input Error: Values were not provided for the following parameters: 1
int(42)
int(43)
array(3) {
  [0]=>
  array(2) {
    ["bool1"]=>
    bool(true)
    ["bool2"]=>
    bool(false)
  }
  [1]=>
  array(2) {
    ["bool1"]=>
    bool(true)
    ["bool2"]=>
    bool(false)
  }
  [2]=>
  array(2) {
    ["bool1"]=>
    bool(true)
    ["bool2"]=>
    bool(false)
  }
}
Caught: SQLSTATE[HY000]: parameter binding failed for parameter 1
Caught: SQLSTATE[HY000]: parameter binding failed for parameter :value
Caught: SQLSTATE[HY000]: parameter binding failed for parameter 2
array(1) {
  [0]=>
  int(42)
}
array(0) {
}
int(43)
bool(false)
int(42)
bool(false)
NULL
bool(true)
int(42)
bool(true)
int(42)
{"a":42,"b":42,"c":21,"d":21}
{"a":"21","b":"21"}
{"a":42,"b":42}
object(Person)#%d (3) {
  ["name"]=>
  string(3) "foo"
  ["numbers"]=>
  array(2) {
    [0]=>
    int(42)
    [1]=>
    int(21)
  }
  ["categories"]=>
  array(2) {
    [0]=>
    string(3) "bar"
    [1]=>
    string(3) "baz"
  }
}
