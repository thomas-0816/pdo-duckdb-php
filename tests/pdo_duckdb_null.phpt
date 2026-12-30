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
  null::union(str varchar), null::uuid, null::bit, null::timetz, null::timestamptz, null::time_ns, null::geometry,
  null::variant, null::bignum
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
string(7) "integer"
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
string(7) "integer"
string(5) "union"
string(4) "uuid"
string(3) "bit"
string(6) "timetz"
string(11) "timestamptz"
string(7) "time_ns"
string(8) "geometry"
string(4) "json"
string(6) "bignum"
array(1) {
  [0]=>
  array(38) {
    ["NULL"]=>
    NULL
    ["CAST(NULL AS BOOLEAN)"]=>
    NULL
    ["CAST(NULL AS "TINYINT")"]=>
    NULL
    ["CAST(NULL AS SMALLINT)"]=>
    NULL
    ["CAST(NULL AS INTEGER)"]=>
    NULL
    ["CAST(NULL AS BIGINT)"]=>
    NULL
    ["CAST(NULL AS "UTINYINT")"]=>
    NULL
    ["CAST(NULL AS "USMALLINT")"]=>
    NULL
    ["CAST(NULL AS "UINTEGER")"]=>
    NULL
    ["CAST(NULL AS "UBIGINT")"]=>
    NULL
    ["CAST(NULL AS FLOAT)"]=>
    NULL
    ["CAST(NULL AS "DOUBLE")"]=>
    NULL
    ["CAST(NULL AS TIMESTAMP)"]=>
    NULL
    ["CAST(NULL AS "DATE")"]=>
    NULL
    ["CAST(NULL AS TIME)"]=>
    NULL
    ["CAST(NULL AS INTERVAL)"]=>
    NULL
    ["CAST(NULL AS "HUGEINT")"]=>
    NULL
    ["CAST(NULL AS "UHUGEINT")"]=>
    NULL
    ["CAST(NULL AS VARCHAR)"]=>
    NULL
    ["CAST(NULL AS "BLOB")"]=>
    NULL
    ["CAST(NULL AS DECIMAL)"]=>
    NULL
    ["CAST(NULL AS "TIMESTAMP_S")"]=>
    NULL
    ["CAST(NULL AS "TIMESTAMP_MS")"]=>
    NULL
    ["CAST(NULL AS "TIMESTAMP_NS")"]=>
    NULL
    ["CAST(NULL AS "ENUM"('a'))"]=>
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
    ["CAST(NULL AS "UUID")"]=>
    NULL
    ["CAST(NULL AS BIT(1))"]=>
    NULL
    ["CAST(NULL AS "TIME WITH TIME ZONE")"]=>
    NULL
    ["CAST(NULL AS "TIMESTAMP WITH TIME ZONE")"]=>
    NULL
    ["CAST(NULL AS "TIME_NS")"]=>
    NULL
    ["CAST(NULL AS "GEOMETRY")"]=>
    NULL
    ["CAST(NULL AS "VARIANT")"]=>
    NULL
    ["CAST(NULL AS "BIGNUM")"]=>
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
  string(7) "integer"
  ["pdo_type"]=>
  int(1)
  ["duckdb:decl_type"]=>
  string(7) "INTEGER"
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
