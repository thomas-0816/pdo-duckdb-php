--TEST--
PDO_duckdb: Test swoole
--EXTENSIONS--
pdo_duckdb
swoole
--FILE--
<?php

$db = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['threads' => 1]]);
$db->exec("CREATE TABLE t (i INTEGER, v VARCHAR)");
$statement = $db->prepare("INSERT INTO t VALUES (?, ?)");
$statement->execute([1, 'hello']);
unset($db);

Swoole\Coroutine\run(function() {
    $wg = new Swoole\Coroutine\WaitGroup();
    for ($i = 0; $i < 5; $i++) {
        $wg->add();
        Swoole\Coroutine::create(function () use ($wg, $i) {
            $pdo = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['threads' => 1]]);
            echo $pdo->query("select $i, sleep_ms(1000 - ($i * 200))")->fetchColumn();
            $wg->done();
        });
    }
    $wg->wait();
    echo 'done', PHP_EOL;
});

Swoole\Coroutine\run(function() {
    $pdo = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['threads' => 5]]);
    $wg = new Swoole\Coroutine\WaitGroup();
    for ($i = 0; $i < 5; $i++) {
        $wg->add();
        Swoole\Coroutine::create(function () use ($wg, $pdo, $i) {
            Swoole\Coroutine::sleep(0.5 - ($i * 0.1));
            echo $pdo->query("select $i")->fetchColumn();
            $wg->done();
        });
    }
    $wg->wait();
    echo 'done', PHP_EOL;
});

Swoole\Coroutine\run(function() {
    $pdo = new PDO('duckdb::memory:', null, null, [PDO::DUCKDB_ATTR_CONFIG => ['threads' => 2]]);
    $wg = new Swoole\Coroutine\WaitGroup();

    /* Hold the connection lock with a slow query. The second coroutine
     * reaches swoole_run() while the lock is taken, so its worker waits
     * on the mutex until the slow query completes. */
    $wg->add();
    Swoole\Coroutine::create(function () use ($wg, $pdo) {
        $pdo->query('SELECT sleep_ms(500)')->fetchAll();
        echo 'slow', PHP_EOL;
        $wg->done();
    });
    $wg->add();
    Swoole\Coroutine::create(function () use ($wg, $pdo) {
        Swoole\Coroutine::sleep(0.1);
        echo $pdo->query('SELECT 42')->fetchColumn(), PHP_EOL;
        $wg->done();
    });
    $wg->wait();
    echo 'done', PHP_EOL;
});

$start = microtime(true);
Swoole\Coroutine\run(function () {
    $fibers = [];
    $fibers[] = new Fiber(function () {
        $db = new PDO('duckdb::memory:s1');
        $db->exec('SELECT sleep_ms(250)');
    });
    $fibers[0]->start();
    $fibers[] = new Fiber(function () {
        $db = new PDO('duckdb::memory:s1');
        $db->exec('SELECT sleep_ms(250)');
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
});
$time = microtime(true) - $start;
if ($time > 0.4 && getenv('ZEND_DONT_UNLOAD_MODULES') !== '1') {
    var_dump($time);
}

$start = microtime(true);
Swoole\Coroutine\run(function () {
    $wg = new Swoole\Coroutine\WaitGroup();
    $wg->add();
    Swoole\Coroutine::create(function () use ($wg) {
        $fibers = [];
        $fibers[] = new Fiber(function () {
            $db = new PDO('duckdb::memory:s2');
            $db->exec('SELECT sleep_ms(250)');
        });
        $fibers[0]->start();
        $fibers[] = new Fiber(function () {
            $db = new PDO('duckdb::memory:s2');
            $db->exec('SELECT sleep_ms(250)');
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
        $wg->done();
    });
    $wg->wait();
});
$time = microtime(true) - $start;
if ($time > 0.4 && getenv('ZEND_DONT_UNLOAD_MODULES') !== '1') {
    var_dump($time);
}

$start = microtime(true);
$db = new PDO('duckdb::memory:');
$fiber = new Fiber(function () use ($db) {
    $db->exec('SELECT sleep_ms(200)');
});
$fiber->start();
Swoole\Coroutine\run(function () use ($db) {
    $wg = new Swoole\Coroutine\WaitGroup();
    $wg->add();
    Swoole\Coroutine::create(function () use ($wg, $db) {
        $db->query('SELECT sleep_ms(200)')->fetchAll();
        $wg->done();
    });
    $wg->wait();
});
while ($fiber->isSuspended()) {
    $fiber->resume();
}
$time = microtime(true) - $start;
if ($time < 0.4 && getenv('ZEND_DONT_UNLOAD_MODULES') !== '1') {
    var_dump($time);
}

?>
--EXPECTF--
43210done
43210done
slow
42
done
