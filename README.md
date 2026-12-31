# PHP PDO Driver for DuckDB

<img width="500" height="273" alt="logo" src="logo.jpg?3" />

DuckDB is an embedded SQL database engine designed for high-performance analytics (OLAP).

`pdo_duckdb` is a native DuckDB database driver for the PHP Data Objects (PDO) interface.\
As a native PHP extension, it is implemented in C/C++ and does not require PHP FFI or preloading.\
Compared to FFI, pdo_duckdb offers much more performance and lower latency by processing query results and type conversions in C/C++.
It is also thread safe and fully tested with FrankenPHP (PHP-ZTS), Swoole, Parallel and Fibers.

The release packages contain pre-compiled binaries for all supported platforms and DuckDB is directly included.\
DuckDB extensions work the same way as they do in DuckDB CLI.

This extension supports all DuckDB types: Text, Numeric, Date, Time, Interval, JSON, Array, Struct, Map, List, Tuple, Type, Enum, Variant, Geometry, Union, Bitstring, Blob, and Boolean.

Supported PHP versions (nts & zts): 8.2, 8.3, 8.4, 8.5, 8.6

Supported operating systems: Ubuntu 22+, Debian 12+, Fedora 42+, openSUSE 16+, AmazonLinux, Arch, Alma 10+, Rocky 10+, Rhel 10+, Alpine, Wolfi OS, Windows Server 2022/2025, macOS 15+

Supported CPU architectures: x86_64/amd64 for Linux and Windows (AVX2-compatible), aarch64/arm64 for Linux and MacOS

Supported SAPIs and async: php-cli, php-fpm, mod_php, FrankenPHP, TrueAsync, Swoole, parallel

Support end: macOS 14 (August 2026), PHP 8.2 (January 2027), Ubuntu 22.04 (April 2027), Debian 12 (April 2027)

## DuckDB 2.0

DuckDB 2.0 brings many new features:

JSON mutation functions, variant functions, nearest joins, group by UNNEST, triggers, $variable shorthand, async IO,
explain (sql), connect/disconnect, deferred constraints and many more

For a complete list, see [What's New in the Docs for 2.0](https://duckdb.org/docs/2.0/whats_new_in_the_docs).

More information about [migrating to DuckDB 2.0](https://duckdb.org/docs/2.0/operations_manual/migration).

2.x backward compatibility settings:

```sql
SET default_transaction_invalidation_policy = 'SYNTACTIC_ERRORS_DO_NOT_INVALIDATE';
```

pdo_duckdb sets `async_threads` by default to 0 to avoid resource shortage on many concurrent PHP requests, see [Security](#security).

__Do I need to update to DuckDB 2.0 immediately?__

DuckDB 1.5.x will be supported until 2027-03-01. More about the [release calendar](https://duckdb.org/release_calendar).

## Install and setup with 🥧 [PIE](https://github.com/php/pie)

```bash
# DuckDB 1.x
pie install thomas-0816/pdo-duckdb-php:^1
# DuckDB 2.x
pie install thomas-0816/pdo-duckdb-php:^2
```

## Install and load on demand with 🥧 [PIE](https://github.com/php/pie)

```bash
# DuckDB 1.x
pie install --skip-enable-extension thomas-0816/pdo-duckdb-php:^1
# DuckDB 2.x
pie install --skip-enable-extension thomas-0816/pdo-duckdb-php:^2

php -d extension=pdo_duckdb some_script.php
```

## Install and setup with 🧟 [FrankenPHP](https://frankenphp.dev/) (Debian/Ubuntu)

```bash
sudo curl -s https://pkg.henderkes.com/api/packages/86/debian/repository.key -o /etc/apt/keyrings/static-php86.asc
echo "deb [signed-by=/etc/apt/keyrings/static-php86.asc] https://pkg.henderkes.com/api/packages/86/debian php-zts main" | \
    sudo tee -a /etc/apt/sources.list.d/static-php86.list
sudo apt-get update
sudo apt-get install php-zts-cli php-zts-pdo frankenphp pie-zts
sudo pie-zts install thomas-0816/pdo-duckdb-php

# test
frankenphp php-cli -r 'print_r((new PDO("duckdb::memory:"))->query("SELECT 42 as n")->fetch(PDO::FETCH_ASSOC));'
```

## Install and setup with Docker

```
FROM php:8.6-cli
RUN <<EOF
    apt-get -y update && apt-get -y --no-install-recommends install unzip
    curl -fsSL -o /tmp/pie https://github.com/php/pie/releases/latest/download/pie.phar
    php /tmp/pie install --no-build-tools-check -v thomas-0816/pdo-duckdb-php
    php -r 'print_r((new PDO("duckdb::memory:"))->query("SELECT 42 as n")->fetch(PDO::FETCH_ASSOC));'
EOF
```

## Usage examples

```php
$duckDb = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['TimeZone' => 'Europe/Berlin']]);
$duckDb->exec('CREATE TABLE table1 (id INTEGER, amount DECIMAL(10, 2), description VARCHAR)');

$statement = $duckDb->prepare('INSERT INTO table1 VALUES (?, ?, ?)');
$statement->execute([1, 42.21, 'Hello DuckDB! 🐘 💓 🦆']);

$statement = $duckDb->query('SELECT * FROM table1');
print_r($statement->fetchAll(PDO::FETCH_ASSOC));

# Array
#     [0] => Array
#         [id] => 1
#         [amount] => 42.21
#         [description] => Hello DuckDB! 🐘 💓 🦆
```

## Open databases from disk or in-memory

```php
$db = new PDO('duckdb::memory:'); // open in-memory database

$db = new PDO('duckdb::memory:label'); // named in-memory database other connections can share

$db = new PDO('duckdb:/tmp/test.db'); // open database file from disk

// open database file as read-only
$db = new PDO('duckdb:/tmp/test.db', null, null, [
    PDO::DUCKDB_ATTR_CONFIG => ['access_mode' => 'read_only']
]);
```

## Read and write Parquet files

```php
$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE table1 (id INTEGER, text VARCHAR USING COMPRESSION zstd, data JSON)");

$statement = $db->prepare('INSERT INTO table1 VALUES (?, ?, ?)');
$statement->execute([1, 'Hello DuckDB 🦆', ['foo' => 'bar', 'baz' => 42]]);

$db->exec("COPY (SELECT * FROM table1) TO '/tmp/table1.parquet' (COMPRESSION zstd)");

foreach ($db->query("SELECT * FROM '/tmp/table1.parquet'", PDO::FETCH_ASSOC) as $row) {
    print_r($row);
}

# Array
#     [id] => 1
#     [text] => Hello DuckDB 🦆
#     [data] => Array
#         [foo] => bar
#         [baz] => 42
```

__Apache Parquet__: very fast and efficient column based storage file format containing one table of data.\
Each column is split into several column groups. Depending on the query, the file can be read partially by certain columns groups.\
Different compression or dictionary algorithms can be applied to each column. Also supports encryption.

## Read CSV files with SQL

```php
$list = [
    ['aaa', 'bbb', 'ccc'],
    ['123', '456', '789'],
    ['aaa', 'bbb', 'ccc']
];
$fp = fopen('/tmp/test.csv', 'w');
foreach ($list as $fields) {
    fputcsv($fp, $fields, ',', '"', "");
}
fclose($fp);

$db = new PDO('duckdb::memory:');
$statement = $db->query("SELECT * FROM '/tmp/test.csv'");
print_r($statement->fetchAll(PDO::FETCH_ASSOC));

# Array
#     [0] => Array
#         [aaa] => 123
#         [bbb] => 456
#         [ccc] => 789
#     [1] => Array
#         [aaa] => aaa
#         [bbb] => bbb
#         [ccc] => ccc
```

## CSV data import

```php
$list = [
    ['aaa', 'bbb'],
    ['123', '456'],
    ['aaa', 'bbb']
];
$fp = fopen('/tmp/test.csv', 'w');
foreach ($list as $fields) {
    fputcsv($fp, $fields, ',', '"', "");
}
fclose($fp);

$db = new PDO('duckdb::memory:');
$db->exec("CREATE TABLE test_csv AS SELECT * FROM '/tmp/test.csv'"); // schema + data import
$db->exec("INSERT INTO test_csv SELECT * FROM '/tmp/test.csv'"); // only import data

print_r($db->query('SHOW test_csv')->fetchAll(PDO::FETCH_ASSOC));

# Array
#     [0] => Array
#         [column_name] => aaa
#         [column_type] => VARCHAR
#         [null] => YES
#     [1] => Array
#         [column_name] => bbb
#         [column_type] => VARCHAR
#         [null] => YES
```

## Read JSON files with SQL

```php
file_put_contents('/tmp/logs.json', json_encode(['log' => 'log text']) . PHP_EOL, FILE_APPEND);
file_put_contents('/tmp/logs.json', json_encode(['log' => 'log text 2']) . PHP_EOL, FILE_APPEND);

$db = new PDO('duckdb::memory:');
$statement = $db->query("SELECT * FROM '/tmp/logs.json'");
print_r($statement->fetchAll(PDO::FETCH_ASSOC));

# Array
#     [0] => Array
#         [log] => log text
#     [1] => Array
#         [log] => log text 2

$db->exec("COPY (SELECT * FROM '/tmp/logs.json') TO '/tmp/logs_json.parquet' (COMPRESSION zstd)");
```

## Read and write Excel files

```php
$db = new PDO('duckdb::memory:');
$db->exec('INSTALL excel; LOAD excel');
$db->exec('CREATE TABLE table1 (id INTEGER, text VARCHAR, amount DECIMAL(10, 2))');

$statement = $db->prepare('INSERT INTO table1 VALUES (?, ?, ?)');
$statement->execute([1, 'Hello Excel 🦆', 42.21]);

$db->exec("COPY (SELECT * FROM table1) TO '/tmp/table1.xlsx'");

$statement = $db->query("SELECT * FROM '/tmp/table1.xlsx'");
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [A1] => 1
#     [B1] => Hello Excel 🦆
#     [C1] => 42.21
```

## Use structured columns with a fixed schema

```php
// s is array{v: string, i: int, a: string[], d: float}

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE table1 (s STRUCT(v VARCHAR, i INTEGER, a VARCHAR[], d DECIMAL))');

$statement = $db->prepare('INSERT INTO table1 VALUES (?)');
$statement->execute([['v' => 'foo', 'i' => 21, 'a' => ['b', 'c'], 'd' => 42.21]]);

$statement = $db->query('SELECT * FROM table1');
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [s] => Array
#         [v] => foo
#         [i] => 21
#         [a] => Array
#             [0] => b
#             [1] => c
#         [d] => 42.21
```

## Vector Similarity Search (HNSW)

```php
$db = new PDO('duckdb::memory:');
$db->exec('INSTALL vss; LOAD vss');

$db->exec('CREATE TABLE table1 (id int primary key, embeddings float[3])');
$db->exec("CREATE INDEX table1_hnsw ON table1 USING HNSW (embeddings) WITH (metric = 'cosine')");

$db->exec('INSERT INTO table1 VALUES (1, [1, 2, 3])');
$db->exec('INSERT INTO table1 VALUES (2, [4, 5, 6])');

$db->exec("PRAGMA hnsw_compact_index('table1_hnsw')"); # after delete

$statement = $db->query('
    SELECT id, array_cosine_distance(embeddings, [1.1, 2.1, 3.1]::FLOAT[3]) as distance
    FROM table1 WHERE distance <= 0.01 ORDER BY distance
');
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [id] => 1
#     [distance] => 0.0001407862
```

For more information about the Vector Similarity Search Extension, see the [documentation](https://duckdb.org/docs/current/core_extensions/vss).

## Views

```php
$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE table1 (id INTEGER, text VARCHAR, amount DECIMAL(10, 2))');
$db->exec("INSERT INTO table1 VALUES (1, 'foo', 42.21)");
$db->exec('CREATE VIEW view1 as SELECT * FROM table1');

$statement = $db->query('SELECT * FROM view1');
print_r($statement->fetchAll(PDO::FETCH_ASSOC));
```

## Transactions

```php
$list = [
    ['aaa', 'bbb', 'ccc'],
    ['123', '456', '789'],
    ['ddd', 'eee', 'fff'],
];
$fp = fopen('/tmp/test.csv', 'w');
foreach ($list as $fields) {
    fputcsv($fp, $fields, ',', '"', "");
}
fclose($fp);

$db = new PDO('duckdb::memory:');
$db->beginTransaction();
$db->exec("CREATE TABLE test_csv AS SELECT * FROM '/tmp/test.csv'");
$db->exec("INSERT INTO test_csv SELECT * FROM '/tmp/test.csv'");
$db->commit();
```

## Cast array columns to JSON-string

```php
$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE table1 (v VARCHAR[])');
$db->exec("INSERT INTO table1 VALUES (['a', 'b'])");

$statement = $db->query('SELECT v FROM table1');
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [v] => Array
#         [0] => a
#         [1] => b

$statement = $db->query('SELECT v::json::varchar as v FROM table1');
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [v] => ["a","b"]
```

## Auto increment columns

```php
$db = new PDO('duckdb::memory:');
$db->exec('CREATE SEQUENCE table1_id');
$db->exec("CREATE TABLE table1 (id INTEGER PRIMARY KEY DEFAULT nextval('table1_id'))");
$statement = $db->query('INSERT INTO table1 VALUES (default) RETURNING *');
print_r($statement->fetch(PDO::FETCH_ASSOC));

# Array
#     [id] => 1
```

## Differences to MySQL / MariaDB

```php
$db = new PDO('duckdb::memory:');
$statement = $db->query("SELECT
    0/0, 1/0, -1/0,
    nullif(0/0, 'NAN'), nullif(1/0, 'INF'), nullif(-1/0, '-INF')");
var_export($statement->fetch(PDO::FETCH_NUM));

# array (
#     0 => NAN, // MySQL,MariaDB: NULL
#     1 => INF, // MySQL,MariaDB: NULL
#     2 => -INF, // MySQL,MariaDB: NULL
#     3 => NULL,
#     4 => NULL,
#     5 => NULL,
# )
```

## Copy data from MySQL or MariaDB to Parquet

Start MariaDB container, create and fill "orders" table:

```bash
docker run --rm -p 3306:3306 -e MARIADB_ROOT_PASSWORD=secret -e MARIADB_DATABASE=testdb mariadb:12
mysql -h 127.0.0.1 -u root -psecret testdb -e "
    CREATE TABLE orders (id integer primary key, customer integer, origin varchar(255));
    INSERT INTO orders VALUES (1, 42, 'shop');
    INSERT INTO orders VALUES (2, 21, 'offline');
"
```

Use DuckDB [MySQL extension](https://duckdb.org/docs/current/core_extensions/mysql) to copy "orders" table from MariaDB to a parquet file:

```php
$db = new PDO('duckdb::memory:');
$db->exec('INSTALL mysql');
$db->exec("ATTACH 'host=127.0.0.1 port=3306 user=root password=secret database=testdb' AS testdb (TYPE mysql)");
$db->exec("COPY (select * from testdb.orders) TO '/tmp/orders.parquet' (FORMAT parquet)");

$rows = $db->query("SELECT * from '/tmp/orders.parquet'")->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);

# Array
#     [0] => Array
#         [id] => 1
#         [customer] => 42
#         [origin] => shop
#     [1] => Array
#         [id] => 2
#         [customer] => 21
#         [origin] => offline
```

## Copy data from PostgreSQL to Parquet

Start PostgreSQL container, create and fill "orders" table:

```bash
docker run --rm -p 5432:5432 -e POSTGRES_PASSWORD=secret postgres:18
PGPASSWORD=secret psql -h 127.0.0.1 -U postgres -c "
    CREATE TABLE orders (id integer primary key, customer integer, origin varchar(255));
    INSERT INTO orders VALUES (1, 42, 'shop');
    INSERT INTO orders VALUES (2, 21, 'offline');
"
```

Use DuckDB [PostgreSQL extension](https://duckdb.org/docs/current/core_extensions/postgres) to copy "orders" table from PostgreSQL to a parquet file:

```php
$db = new PDO('duckdb::memory:');
$db->exec('INSTALL postgres');
$db->exec("ATTACH 'host=127.0.0.1 port=5432 user=postgres password=secret' AS testdb (TYPE postgres)");
$db->exec("COPY (select * from testdb.orders) TO '/tmp/orders.parquet' (FORMAT parquet)");

$rows = $db->query("SELECT * from '/tmp/orders.parquet'")->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);

# Array
#     [0] => Array
#         [id] => 1
#         [customer] => 42
#         [origin] => shop
#     [1] => Array
#         [id] => 2
#         [customer] => 21
#         [origin] => offline
```

## Bulk data insertion

Inserting many rows one by one is slow, use a single query to perform bulk data insertion (1M rows in <1s).

```php
$data = [];
for ($i = 0; $i < 1_000_000; $i++) {
    $data[] = [$i, 'foo' . $i];
}

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t1 (i1 integer, v1 varchar)');
$db->prepare("INSERT INTO t1 SELECT value->>0, value->>1 FROM json_each(?)")->execute([$data]);
echo $db->query('SELECT count(*) from t1')->fetchColumn(); // 1000000
```

```php
$data = [];
for ($i = 0; $i < 1_000_000; $i++) {
    $data[] = ['i1' => $i, 'v1' => 'foo' . $i];
}

$db = new PDO('duckdb::memory:');
$db->exec('CREATE TABLE t1 (i1 integer, v1 varchar)');
$db->prepare("INSERT INTO t1 SELECT value->>'i1', value->>'v1' FROM json_each(?)")->execute([$data]);
echo $db->query('SELECT count(*) from t1')->fetchColumn(); // 1000000
```

## Read public data using HTTPs, JSON, CSV and Parquet

Query weather data:

```php
$db = new PDO('duckdb::memory:');

$url = 'https://bulk.meteostat.net/v2/stations/lite.json.gz';
$rows = $db->query("select id, name.en from read_json('{$url}') WHERE name.en like '%Berlin%' limit 2");
echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC)), PHP_EOL;

$url = 'https://data.meteostat.net/hourly/2026/10381.csv.gz';
$rows = $db->query("select hour, temp from read_csv('{$url}') where year = 2026 and month = 7 and day = 25 and hour > 9 limit 4");
echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC)), PHP_EOL;

# [{"id":"10381","en":"Berlin \/ Dahlem"},{"id":"10382","en":"Berlin \/ Tegel"}]
# [{"hour":10,"temp":24.1},{"hour":11,"temp":25.5},{"hour":12,"temp":26.4},{"hour":13,"temp":27.4}]
```

Download and query historical data from Deutsche Bahn:

```php
# wget https://huggingface.co/datasets/piebro/deutsche-bahn-data/resolve/main/monthly_processed_data/data-2026-07.parquet

$db = new PDO('duckdb::memory:');
$rows = $db->query("
    SELECT train_type, train_number, round(avg(delay_in_min)) as delay_avg, count(*) as count
    FROM 'data-2026-07.parquet' WHERE train_type = 'ICE'
    GROUP BY train_number, train_type
    ORDER BY delay_avg DESC
    LIMIT 10
");
print_r(array_map('json_encode', $rows->fetchAll(PDO::FETCH_ASSOC)));

$rows = $db->query("
    SELECT train_number, station_name, delay_in_min, hour(time) as hour, departure_is_canceled
    FROM 'data-2026-07.parquet'
    WHERE train_number = 647 AND time::date = '2026-07-11'
");
print_r(array_map('json_encode', $rows->fetchAll(PDO::FETCH_ASSOC)));

# Array
#     {"train_type":"ICE","train_number":"647","delay_avg":70,"count":35}
#     {"train_type":"ICE","train_number":"1541","delay_avg":66,"count":198}
#     {"train_type":"ICE","train_number":"79152","delay_avg":44,"count":2}
#     {"train_type":"ICE","train_number":"2587","delay_avg":44,"count":72}
#     {"train_type":"ICE","train_number":"2214","delay_avg":43,"count":159}
#     {"train_type":"ICE","train_number":"953","delay_avg":42,"count":79}
#     {"train_type":"ICE","train_number":"2311","delay_avg":42,"count":289}
#     {"train_type":"ICE","train_number":"859","delay_avg":41,"count":80}
#     {"train_type":"ICE","train_number":"526","delay_avg":41,"count":337}
#     {"train_type":"ICE","train_number":"2512","delay_avg":39,"count":28}
# Array
#     {"train_number":"647","station_name":"Dortmund Hbf","delay_in_min":82,"hour":0,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Hamm (Westf) Hbf","delay_in_min":120,"hour":1,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Bielefeld Hbf","delay_in_min":120,"hour":1,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Minden (Westf)","delay_in_min":123,"hour":2,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Hannover Hbf","delay_in_min":138,"hour":2,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Wolfsburg Hbf","delay_in_min":135,"hour":3,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Berlin Hauptbahnhof","delay_in_min":121,"hour":4,"departure_is_canceled":true}
#     {"train_number":"647","station_name":"Berlin S\u00fcdkreuz","delay_in_min":120,"hour":4,"departure_is_canceled":false}
#     {"train_number":"647","station_name":"Berlin-Spandau","delay_in_min":146,"hour":4,"departure_is_canceled":false}
```

## Read private data using REST APIs

```php
$url = 'https://httpbin.org/headers';

$db = new PDO('duckdb::memory:');

$db->exec("CREATE SECRET http_auth (TYPE http, SCOPE '{$url}', BEARER_TOKEN 'some secret')");
# $db->exec("CREATE SECRET http_auth IN connection (TYPE http, SCOPE '{$url}', BEARER_TOKEN 'some secret')"); // DuckDB 2.x

$rows = $db->query("SELECT * FROM read_json('{$url}')");
print_r($rows->fetchAll(PDO::FETCH_ASSOC));

# Array
#     Array
#         [headers] => Array
#             [Accept] => */*
#             [Authorization] => Bearer some secret
#             [Host] => httpbin.org
#             [User-Agent] => duckdb/v1.5.6(linux_amd64) capi
#             [X-Amzn-Trace-Id] => Root=1-6aab0271-2c027dfa07bc6def14ce4e72
```

See the documentation for [managing secrets](https://duckdb.org/docs/current/configuration/secrets_manager) and [read_json()](https://duckdb.org/docs/current/data/json/loading_json).

## Read data from S3, write data to S3

Start [RustFS](https://rustfs.com) container, create new "my-bucket" bucket:

```bash
docker run --rm -p 9000:9000 rustfs/rustfs --access-key "access-key" --secret-key "secret-key"
docker run --network host --entrypoint sh rustfs/rc -c "
  rc alias set local http://127.0.0.1:9000 'access-key' 'secret-key'
  rc bucket create local/my-bucket"
```

Use DuckDB [httpfs](https://duckdb.org/docs/current/core_extensions/httpfs/s3api) extension to read and write data from/to S3:

```php
$db = new PDO('duckdb::memory:');
// set credentials
$db->exec("CREATE SECRET rustfs (TYPE s3, ENDPOINT '127.0.0.1:9000', USE_SSL false,
    URL_STYLE 'path', KEY_ID 'access-key', SECRET 'secret-key')");
// $db->exec("CREATE SECRET rustfs IN connection (TYPE s3, ENDPOINT '127.0.0.1:9000', USE_SSL false,
//     URL_STYLE 'path', KEY_ID 'access-key', SECRET 'secret-key')"); // DuckDB 2.x
// write data to S3
$db->exec("COPY ( select 'bar' as foo ) TO 's3://my-bucket/numbers.parquet' (FORMAT parquet)");
// read data from S3
$row = $db->query("SELECT * FROM 's3://my-bucket/numbers.parquet'");
print_r($row->fetch(PDO::FETCH_ASSOC));

# Array
#     [foo] => bar
```

## Client-server mode (Quack Remote Protocol)

Start the DuckDB server (HTTP):

```bash
# localhost, port 9494, HTTP
duckdb database.duckdb --cmd "CALL quack_serve('quack:127.0.0.1:9494', token='secret');"
```

Client connect (HTTP):

```php
$client = new PDO('duckdb::memory:', null, null, [
    PDO::ATTR_EMULATE_PREPARES => true, # quack does not support native prepares
    PDO::DUCKDB_ATTR_INIT_COMMAND => "ATTACH 'quack:127.0.0.1:9494' AS remote (TOKEN 'secret'); CONNECT remote;"
]);
$client->exec('CREATE TABLE IF NOT EXISTS table1 (v VARCHAR, v2 VARCHAR)');
$statement = $client->prepare("INSERT INTO table1 VALUES (?, ?)");
$statement->execute(['foo', 'bar']);

$statement = $client->query('SELECT * FROM table1');
print_r($statement->fetchAll(PDO::FETCH_ASSOC));
```

Start the DuckDB server (HTTPs):

```bash
# get secret
cat /proc/sys/kernel/random/uuid

# public server, port 9494, HTTPs, creates self-signed certificates
duckdb database.duckdb --cmd "CALL quack_serve('quack:0.0.0.0:9494', token='<secret>', allow_other_hostname=true, disable_ssl=false);"

# get ssl-fingerprint
openssl x509 -in ~/.duckdb/extension_data/quack/server.pem -noout -fingerprint -sha256 | cut -d'=' -f2
```

Client connect (HTTPs):

```php
$client = new PDO('duckdb::memory:', null, null, [
    PDO::ATTR_EMULATE_PREPARES => true,
    PDO::DUCKDB_ATTR_INIT_COMMAND => "ATTACH 'quack:127.0.0.1:9494' AS remote (TOKEN '<secret>',
        SSL_FINGERPRINT '<ssl-fingerprint>'); CONNECT remote;"
]);
...
```

For more information about the Quack Remote Protocol, see the [documentation](https://duckdb.org/docs/current/quack/overview).

## Community extensions

open_prompt integrates LLMs into your SQL queries:

```php
# ./llama-server -hf JetBrains/Mellum2-12B-A2.5B-Thinking-GGUF-Q4_K_M --parallel 1 --ctx-size 16384 --temp 0.6 --top-k 20 --reasoning off

$db = new PDO('duckdb::memory:');
$db->exec('INSTALL open_prompt FROM community');
$db->exec('LOAD open_prompt');
$db->exec("SET VARIABLE openprompt_api_url = 'http://127.0.0.1:8080/v1/chat/completions'");
$db->exec('create table customers (id integer primary key, name varchar, birth_date date)');
$result = $db->query("
    SELECT open_prompt('write duckdb sql, no markdown, find customers older than 30, schema: ' || group_concat(sql))
    FROM duckdb_tables()")->fetch(PDO::FETCH_COLUMN);
echo $result, PHP_EOL;

# SELECT * FROM customers WHERE age(birth_date) > 30;
```

More extensions: [List of Core Extensions](https://duckdb.org/docs/current/core_extensions/overview), [List of Community Extensions](https://duckdb.org/community_extensions/list_of_extensions)

__Note__: Community extensions are third party projects, NOT maintained or reviewed by the DuckDB team.

## Performance

DuckDB is extremely fast when it comes to analytic queries.\
Here is an example with 10M rows, performing in __170ms on 4 threads with 128M ram__:

```sql
.timer on
/* generate 10M rows with random data */
COPY (
    SELECT i,
        (random()*1_000)::decimal(11,2) as d1,
        (random()*1_000)::int as i1,
        to_hex((random()*100000)::int) as h1,
        to_timestamp((i+1_0000_000) * random() * 100)::timestamp as created
    FROM generate_series(10_000_000) s(i)
) TO '/tmp/test.parquet' (format parquet, compression zstd);
/* Run Time (s): real 4.158 user 4.002094 sys 0.154674 */

SET threads = 4;
SET memory_limit = '128M';
SELECT count(*), sum(i), avg(d1), stddev(i1), avg(length(h1)), avg(date_diff('day', current_date, created))
FROM '/tmp/test.parquet';
/* Run Time (s): real 0.170 user 0.616465 sys 0.051658 */
```

## Concurrent/Parallel Queries with Fibers (nts & zts)

```php
$fibers = [];
for ($i = 0; $i < 8; $i++) {
    $fiber = new Fiber(function() use ($i): int {
        $db = new PDO('duckdb::memory:'); // DuckDB: 1 connection per query
        $db->exec('select sleep_ms(1000)'); // executed in worker thread
        return $i;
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

foreach ($fibers as $fiber) {
    var_dump($fiber->getReturn());
}
# total runtime 1s
```

## Security

Use SQL `SET variable = value;` or put the settings inside the PDO::DUCKDB_ATTR_CONFIG connection [options array](#usage-examples):

```sql
# Disable extension loading
SET autoload_known_extensions = false;
SET autoinstall_known_extensions = false;
SET allow_community_extensions = false;
SET allow_persistent_secrets = false;

# Disable external file access, directory white listing
SET allowed_directories = ['/tmp'];
SET enable_external_access = false;

# Resource limits
SET threads = 4;
SET memory_limit = '4GB';
SET max_temp_directory_size = '4GB';
SET allowed_configs = ['memory_limit', 'threads'];
SET temp_directory = '/mnt/storage';

# Lock configuration
SET lock_configuration = true;

# Disable compression
SET force_compression='uncompressed';

# external file cache on disk instead of in-memory (DuckDB 2.x)
SET external_file_cache_spill = true;

# Query timeout (DuckDB 2.x, e.g. 30s)
SET max_execution_time = 30000;

# Request a checkpoint on database detach (DuckDB 2.x)
SET checkpoint_on_detach = 'ENABLED';

# Async IO resource limits (DuckDB 2.x)
SET async_threads = 4;
SET read_ahead_depth = 4;
SET http_client_pool_capacity = 4;

# Disable fsync (DuckDB 2.x)
SET fsync_mode = 'none';

# Faster imports
SET preserve_insertion_order = false;
SET checkpoint_threshold = '128MB';
```

A complete list is available in the DuckDB documentation: [Securing DuckDB](https://duckdb.org/docs/current/operations_manual/securing_duckdb/overview).\
Asynchronous I/O is described [here](https://duckdb.org/docs/current/data/io).

You can also run SQL statements when the connection is estabilshed using PDO::DUCKDB_ATTR_INIT_COMMAND:

```php
$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_INIT_COMMAND =>
    "SET threads = 2; SET async_threads = 4; SET memory_limit = '4GB';"]);
```

or use the PDO::DUCKDB_ATTR_CONFIG connection options array:

```php
$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG =>
    ['threads' => 2, 'async_threads' => 4, 'memory_limit' => '4GB']]);
```

Data-at-Rest Encryption (AES-GCM-256):

```php
$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_INIT_COMMAND =>
    "ATTACH '/tmp/encrypted.db' AS encrypted (ENCRYPTION_KEY 'secret'); USE encrypted;"]);
```

Parquet Encryption (AES-GCM-256):

```php
$key = '01234567890123456789012345678912'; // 32 bytes = AES-256
$db = new PDO('duckdb::memory:');
$db->exec("COPY (SELECT 42) TO '/tmp/encrypted.parquet' (encryption_config {footer_key_value: '{$key}'})");
$statement = $db->query("SELECT * from read_parquet('/tmp/encrypted.parquet', encryption_config = {footer_key_value: '{$key}'})");
print_r($statement->fetchAll(PDO::FETCH_ASSOC));
```

The DuckDB security model is described [here](https://duckdb.org/security).

## Compile NTS

```bash
git clone --depth=1 --branch=main https://github.com/thomas-0816/pdo-duckdb.git
cd pdo_duckdb

wget https://github.com/duckdb/duckdb/releases/download/v2.0.1/duckdb-static-libs-linux-amd64.tar.gz
tar xvzf duckdb-static-libs-linux-amd64.tar.gz
tar xvzf libduckdb-src.tar.gz

phpize
./configure --with-pdo-duckdb CC=gcc CXX=g++
# ./configure --with-pdo-duckdb CC=clang CXX=clang++
make
NO_INTERACTION=1 TEST_PHP_ARGS="--show-diff --show-clean -q" make test

sudo make install
sudo sh -c 'echo "extension=pdo_duckdb.so" > /etc/php/8.6/mods-available/pdo_duckdb.ini'
sudo phpenmod pdo_duckdb

php -m | grep duckdb
php test.php
```

## Compile ZTS

```bash
git clone --depth=1 --branch=main https://github.com/thomas-0816/pdo-duckdb.git
cd pdo_duckdb

wget https://github.com/duckdb/duckdb/releases/download/v2.0.1/duckdb-static-libs-linux-amd64.tar.gz
tar xvzf duckdb-static-libs-linux-amd64.tar.gz
tar xvzf libduckdb-src.tar.gz

phpize-zts
./configure --with-pdo-duckdb --with-php-config=php-config-zts CC=gcc CXX=g++
# ./configure --with-pdo-duckdb --with-php-config=php-config-zts CC=clang CXX=clang++
make
NO_INTERACTION=1 TEST_PHP_ARGS="--show-diff --show-clean -q" make test

sudo make install
sudo sh -c 'echo "extension=pdo_duckdb.so" > /etc/php-zts/conf.d/pdo_duckdb.ini'

php-zts -m | grep duckdb
php-zts test.php
```

## Install with Parallel

```bash
sudo curl -s https://pkg.henderkes.com/api/packages/86/debian/repository.key -o /etc/apt/keyrings/static-php86.asc
echo "deb [signed-by=/etc/apt/keyrings/static-php86.asc] https://pkg.henderkes.com/api/packages/86/debian php-zts main" | \
    sudo tee -a /etc/apt/sources.list.d/static-php86.list
sudo apt-get update
sudo apt-get install php-zts-cli php-zts-pdo php-zts-parallel pie-zts
sudo pie-zts install thomas-0816/pdo-duckdb-php
# test
php-zts -r 'print_r((new PDO("duckdb::memory:"))->query("SELECT 42 as n")->fetch(PDO::FETCH_ASSOC));'
php test_parallel.php
```

Learn more about [Parallel](https://github.com/krakjoe/parallel).

## Parallel example

```php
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
# total runtime 1s
```

## Install with Swoole

```bash
echo "deb https://packages.sury.org/php/ noble main" >/etc/apt/sources.list.d/ondrej-php.list
curl -s https://packages.sury.org/php/apt.gpg >/etc/apt/trusted.gpg.d/php.gpg
sudo apt-get -y update
sudo apt-get -y --no-install-recommends install php8.5-cli php8.5-swoole
curl -fsSL -o /tmp/pie https://github.com/php/pie/releases/latest/download/pie.phar
sudo php /tmp/pie install thomas-0816/pdo-duckdb-php
# test
php -r 'print_r((new PDO("duckdb::memory:"))->query("SELECT 42 as n")->fetch(PDO::FETCH_ASSOC));'
php test_swoole.php
```

Learn more about [Swoole](https://www.swoole.com).

## Swoole example

```php
ini_set('swoole.aio_thread_num', 8); // default: max. number of CPU cores
// server workers: $server->set(['worker_num' => 8]);
$start = microtime(true);
Swoole\Coroutine\run(function() {
    $results = [];
    $waitGroup = new Swoole\Coroutine\WaitGroup();
    for ($i = 0; $i < 8; $i++) {
        $waitGroup->add();
        Swoole\Coroutine::create(function () use ($waitGroup, $i, &$results) {
            $pdo = new PDO('duckdb::memory:');
            // $pdo = new PDO('duckdb:/tmp/test.db', null, null, [
            //     PDO::DUCKDB_ATTR_CONFIG => ['access_mode' => 'read_only']]); # SWOOLE_PROCESS
            // $pdo = new PDO('duckdb:/tmp/test.db'); # SWOOLE_THREAD
            $pdo->exec('select sleep_ms(1000)');
            $results[] = $i;
            echo '.';
            $waitGroup->done();
        });
    }
    $waitGroup->wait(10);
    print_r($results);
});
echo microtime(true) - $start, PHP_EOL; // 1 second
```

Client-server mode (Quack Remote Protocol):

```bash
# start the DuckDB server
duckdb database.duckdb --cmd "
    CALL quack_serve('quack:127.0.0.1:9494', token='secret');
    CREATE TABLE IF NOT EXISTS table1 (v VARCHAR, v2 VARCHAR);"
```

```php
# run the clients
Swoole\Coroutine\run(function() {
  $sql = "ATTACH 'quack:127.0.0.1:9494' AS remote (TOKEN 'secret'); USE remote;";
  $waitGroup = new Swoole\Coroutine\WaitGroup();
  for ($i = 0; $i < 8; $i++) {
    $waitGroup->add();
    Swoole\Coroutine::create(function () use ($waitGroup, $sql) {
      $client = new PDO('duckdb::memory:', null, null, [
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::DUCKDB_ATTR_INIT_COMMAND => $sql,
      ]);
      $client->exec("INSERT INTO table1 VALUES ('foo', 'bar')");
      $waitGroup->done();
    });
  }
  $waitGroup->wait(10);
});
```

Learn more about [concurrency in DuckDB](https://duckdb.org/docs/current/connect/concurrency).

## Compile with PHP TrueAsync

```bash
docker build --no-cache -f Dockerfile.trueasync2 -t pdo_duckdb_trueasync2 .
docker run --rm pdo_duckdb_trueasync2 php -m
docker run --rm -v $(pwd):/app pdo_duckdb_trueasync2 php /app/test_trueasync.php
```

## Backup and Restore

Backup as .duckdb file:

```php
$db = new PDO('duckdb:/tmp/my_database.duckdb');
$db->exec("ATTACH '/tmp/backup.duckdb' AS backup");
$db->exec('COPY FROM DATABASE my_database TO backup');
$db->exec('DETACH backup');
```

Backup and restore as SQL + Parquet:

```php
$db = new PDO('duckdb:/tmp/my_database.duckdb');
$db->exec('CREATE TABLE t1 AS FROM generate_series(1000)');
$db->exec("EXPORT DATABASE '/tmp/backup/' (FORMAT parquet, COMPRESSION zstd)");

$restore = new PDO('duckdb:/tmp/my_database_restore.duckdb');
$restore->exec("IMPORT DATABASE '/tmp/backup/'");
var_dump($restore->query('SELECT count(*) from t1')->fetchColumn());
```

Learn more about [export and import statements](https://duckdb.org/docs/current/sql/statements/export).

## Features not implemented

- Custom UDF scalar functions: requires calling PHP functions in parallel which is not supported by NTS and would be very slow
- Custom UDF table functions: using `select * from json_each('<json_string>')` gives better performance and is easier to use
- Appender API: using `insert into ... select value->>0, ... from json_each('<json_string>')` is easier to use, gives almost the same performance and provides better error handling
- open_basedir: only provides security on application level, use real sandboxes like [nono](https://github.com/nolabs-ai/nono) or lightweight VMs like [firecracker](https://github.com/firecracker-microvm/firecracker) instead
- max_execution_time: similar to curl, max_execution_time from php.ini does not interrupt queries, use the DuckDB setting `set max_execution_time = 1000*seconds;` instead
- persistent connections: opening a connection to DuckDB is already very fast, a reset function for the database session is currently not available in DuckDB
- ERRMODE_SILENT, ERRMODE_WARNING: the standard for PHP and all frameworks is ERRMODE_EXCEPTION

## Why DuckDB?

https://duckdb.org/why_duckdb

Like SQLite, DuckDB embeds directly into host applications as a library, eliminating the need for network serialization and separate server setups.
It uses columnar storage and vectorized processing, running analytics 10–100x faster than traditional row-oriented databases.
DuckDB spills data to disk if needed, allowing to process datasets much larger than available system RAM.
It includes an advanced query optimizer that handles joins, subqueries, expressions and filters.\
DuckDB can directly query flat files (JSON, CSV, and Parquet) directly via SQL without needing to import the data first.
Flat files can be read directly from disk, network attached storage or S3 comatible cloud storage.\
Data is processed in cache-friendly batches on a multi-core architecture, allowing modern hardware to operate on arrays of data simultaneously.
For analytical queries that only require a few metrics, DuckDB reads only the relevant columns from disk/memory, saving I/O and CPU cycles.
This brings data warehouse-level performance to any laptop or server.

## FAQ

> Do I need an extra server for DuckDB?

No. DuckDB runs completely embedded inside of PHP as an extension, just like SQLite.

> How much RAM and CPU do I need for DuckDB?

DuckDB normally runs good with 1-4 GB RAM and 2-4 CPU cores.

> How good is the compression with Parquet and zstd?

For logs you normally achieve compression rates of 50-100x.

> Who is owning DuckDB?

The DuckDB project is owned by the [DuckDB Foundation](https://duckdb.foundation), a non-profit organization from Amsterdam.

> Can I get support for DuckDB?

Yes. Support is available on GitHub, see the [community support](https://duckdb.org/community_support) page for details.

> Can I get support for pdo_duckdb?

Yes. Just open an Issue or a Pull request.

> Is the PHP PDO Driver for DuckDB developed by the DuckDB project?

No. This is a third-party open-source community project.

> Is DuckDB fully open-source?

Yes. DuckDB and all components are fully open-source under the MIT license.

## Development

```bash
# sanity check to detect crashes
php -d extension=$(pwd)/modules/pdo_duckdb.so test.php

php run-tests.php --show-diff --show-clean -q
php-zts run-tests.php --show-diff --show-clean -q

clang-format-20 -i *.c *.cpp php_pdo_duckdb.h
intercept-build-20 make && run-clang-tidy-20 -p . -quiet

# code coverage
docker build --progress=plain -f Dockerfile.coverage -t pdo_duckdb_coverage .
docker run --rm -w /pdo-duckdb-php/ pdo_duckdb_coverage /bin/sh -c 'tar -cf - ./coverage/' | tar -xvf - --one-top-level=coverage/
chromium coverage/coverage/index.html

# vulnerability, secret, misconfiguration and license scanning
trivy fs --scanners vuln,secret,misconfig,license --exit-code 1 .
```

## Symfony, Laravel, Quack

- [Doctrine DBAL for DuckDB](https://github.com/thomas-0816/doctrine-dbal-duckdb)
- [Laravel Eloquent driver for DuckDB](https://github.com/thomas-0816/laravel-duckdb)
- [(Pure) PHP client for DuckDB Quack Remote Protocol](https://github.com/thomas-0816/duckdb-quack-protocol-php)

## DuckDB Resources

- [Ducks in a Column (Advanced DuckDB SQL)](https://duckdb.org/2026/11/10/ducks-in-a-column)
- [DuckDB Friendly SQL](https://duckdb.org/docs/current/sql/dialect/friendly_sql)
- [DuckDB documentation](https://duckdb.org/docs/current/)
- [DuckDB engineering blog](https://duckdb.org/news/)
- [Awesome DuckDB](https://github.com/davidgasquez/awesome-duckdb)
- [DuckDB books](https://duckdb.org/library/?type=book)
- [DuckDB talks](https://duckdb.org/library/?type=talk)

## Useful articles

- Free Disk Space Reclaiming: <https://duckdblab.org/en/post/duckdb-vacuum-reclaim-space/>
- Materialized Views Reimagined: <https://duckdblab.org/en/post/duckdb-ctas-parquet-data-product-backend/>

## AI Disclosure

The C code is written by AI, the tests are written without AI.

## License

MIT License
