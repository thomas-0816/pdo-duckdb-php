--TEST--
PDO_duckdb: Test list
--EXTENSIONS--
pdo_duckdb
--FILE--
<?php

$db = new PDO('duckdb::memory:');

$statement = $db->query("SELECT
  null, null::boolean, null::tinyint, null::smallint, null::integer, null::bigint, null::utinyint, null::usmallint,
  null::uinteger, null::ubigint, null::float, null::double, null::timestamp, null::date, null::time, null::interval,
  null::hugeint, null::uhugeint, null::varchar, null::blob, null::decimal, null::timestamp_s, null::timestamp_ms,
  null::timestamp_ns, null::enum('a'), null::struct(duck integer), null::integer[], null::integer[1], map_from_entries(null),
  null::union(str varchar), null::uuid, null::bit, null::timetz, null::timestamptz, null::timestamptz_ns, null::time_ns, null::geometry,
  null::variant, null::bignum, null::struct, row(), null::map(int, int), NULL::TYPE
");
$columnCount = $statement->columnCount();
for ($i = 0; $i < $columnCount; $i++) {
  var_dump($statement->getColumnMeta($i)['native_type']);
}
var_dump($statement->fetchAll(PDO::FETCH_ASSOC));

$statement = $db->query('select null::varchar union select null::integer[] union select null::struct(i1 integer)');
var_dump($statement->fetch(PDO::FETCH_ASSOC));
var_dump($statement->getColumnMeta(0));

$statement = $db->query("select 'null'::JSON, NULL::JSON");
var_dump($statement->fetch(PDO::FETCH_ASSOC));
var_dump($statement->getColumnMeta(0));
var_dump($statement->getColumnMeta(1));

$db->exec('CREATE TABLE t AS SELECT NULL AS x');
$statement = $db->query('select * from t');
var_dump($statement->fetch(PDO::FETCH_ASSOC));
var_dump($statement->getColumnMeta(0));

?>
--EXPECTF--
string(4) "null"
string(7) "boolean"
string(7) "tinyint"
string(8) "smallint"
string(7) "integer"
string(6) "bigint"
string(8) "utinyint"
string(9) "usmallint"
string(8) "uinteger"
string(7) "ubigint"
string(5) "float"
string(6) "double"
string(9) "timestamp"
string(4) "date"
string(4) "time"
string(8) "interval"
string(7) "hugeint"
string(8) "uhugeint"
string(7) "varchar"
string(4) "blob"
string(7) "decimal"
string(11) "timestamp_s"
string(12) "timestamp_ms"
string(12) "timestamp_ns"
string(4) "enum"
string(6) "struct"
string(4) "list"
string(7) "unknown"
string(4) "null"
string(5) "union"
string(4) "uuid"
string(3) "bit"
string(6) "timetz"
string(11) "timestamptz"
string(14) "timestamptz_ns"
string(7) "time_ns"
string(8) "geometry"
string(4) "json"
string(6) "bignum"
string(6) "struct"
string(6) "struct"
string(3) "map"
string(4) "type"
array(1) {
  [0]=>
  array(43) {
    ["NULL"]=>
    NULL
    ["CAST(NULL AS BOOLEAN)"]=>
    NULL
    ["CAST(NULL AS tinyint)"]=>
    NULL
    ["CAST(NULL AS SMALLINT)"]=>
    NULL
    ["CAST(NULL AS INTEGER)"]=>
    NULL
    ["CAST(NULL AS BIGINT)"]=>
    NULL
    ["CAST(NULL AS utinyint)"]=>
    NULL
    ["CAST(NULL AS usmallint)"]=>
    NULL
    ["CAST(NULL AS uinteger)"]=>
    NULL
    ["CAST(NULL AS ubigint)"]=>
    NULL
    ["CAST(NULL AS FLOAT)"]=>
    NULL
    ["CAST(NULL AS double)"]=>
    NULL
    ["CAST(NULL AS TIMESTAMP)"]=>
    NULL
    ["CAST(NULL AS date)"]=>
    NULL
    ["CAST(NULL AS TIME)"]=>
    NULL
    ["CAST(NULL AS INTERVAL)"]=>
    NULL
    ["CAST(NULL AS hugeint)"]=>
    NULL
    ["CAST(NULL AS uhugeint)"]=>
    NULL
    ["CAST(NULL AS VARCHAR)"]=>
    NULL
    ["CAST(NULL AS blob)"]=>
    NULL
    ["CAST(NULL AS DECIMAL)"]=>
    NULL
    ["CAST(NULL AS timestamp_s)"]=>
    NULL
    ["CAST(NULL AS timestamp_ms)"]=>
    NULL
    ["CAST(NULL AS timestamp_ns)"]=>
    NULL
    ["CAST(NULL AS enum('a'))"]=>
    NULL
    ["CAST(NULL AS STRUCT(duck INTEGER))"]=>
    NULL
    ["CAST(NULL AS INTEGER[])"]=>
    NULL
    ["CAST(NULL AS INTEGER[1])"]=>
    NULL
    ["map_from_entries(NULL)"]=>
    NULL
    ["CAST(NULL AS UNION(str VARCHAR))"]=>
    NULL
    ["CAST(NULL AS uuid)"]=>
    NULL
    ["CAST(NULL AS BIT)"]=>
    NULL
    ["CAST(NULL AS timetz)"]=>
    NULL
    ["CAST(NULL AS timestamptz)"]=>
    NULL
    ["CAST(NULL AS timestamptz_ns)"]=>
    NULL
    ["CAST(NULL AS time_ns)"]=>
    NULL
    ["CAST(NULL AS GEOMETRY)"]=>
    NULL
    ["CAST(NULL AS VARIANT)"]=>
    NULL
    ["CAST(NULL AS bignum)"]=>
    NULL
    ["CAST(NULL AS STRUCT)"]=>
    NULL
    [""row"()"]=>
    array(0) {
    }
    ["CAST(NULL AS MAP(INTEGER, INTEGER))"]=>
    NULL
    ["CAST(NULL AS TYPE)"]=>
    NULL
  }
}
array(1) {
  ["CAST(NULL AS VARCHAR)"]=>
  NULL
}
array(7) {
  ["native_type"]=>
  string(4) "list"
  ["pdo_type"]=>
  int(3)
  ["duckdb:decl_type"]=>
  string(9) "INTEGER[]"
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(21) "CAST(NULL AS VARCHAR)"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(2) {
  ["CAST('null' AS "JSON")"]=>
  NULL
  ["CAST(NULL AS "JSON")"]=>
  NULL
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
  string(22) "CAST('null' AS "JSON")"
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
  string(20) "CAST(NULL AS "JSON")"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
array(1) {
  ["x"]=>
  NULL
}
array(7) {
  ["native_type"]=>
  string(4) "null"
  ["pdo_type"]=>
  int(0)
  ["duckdb:decl_type"]=>
  string(6) ""NULL""
  ["flags"]=>
  array(0) {
  }
  ["name"]=>
  string(1) "x"
  ["len"]=>
  int(0)
  ["precision"]=>
  int(0)
}
