<?php

function alphanoSeedInsert(PDO $pdo, string $table, array $values): int
{
    // Trusted internal table names only. Fill required legacy columns for strict MySQL.
    foreach ($pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        if (array_key_exists($c['Field'], $values) === false && $c['Null'] === 'NO' && $c['Default'] === null && str_contains($c['Extra'], 'auto_increment') === false) {
            $values[$c['Field']] = preg_match('/int|decimal|float|double/', $c['Type']) === 1 ? 0 : '';
        }
    }
    $cols = array_keys($values);
    $stmt = $pdo->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
    $stmt->execute(array_values($values));
    return (int) $pdo->lastInsertId();
}

function alphanoInstallAssertFresh(string $root): void
{
    if (is_file($root . '/config/local.php') === true || is_file($root . ALPHANO_INSTALLED_LOCK) === true) {
        throw new DomainException('Installazione gi� completata.');
    }
}

function alphanoInstallAssertRequirements(): void
{
    foreach (alphanoInstallRequirements() as $label => $ok) {
        if ($ok === false) {
            throw new DomainException('Requisito mancante: ' . $label);
        }
    }
}

function alphanoInstallAssertConsent(array $in, string $root): void
{
    $acceptedRisk = ($in['accept_php_risk'] ?? '') === '1';
    if (alphanoRuntimeWarning() !== '' && $acceptedRisk === false) {
        throw new DomainException('Per proseguire con questa versione PHP, leggi l\'avviso e accetta esplicitamente il rischio. Nessuna tabella � stata creata.');
    }
    $acceptedLicense = ($in['accept_license'] ?? '') === '1';
    $hash = $in['license_hash'] ?? null;
    $hashMatches = is_string($hash) && hash_equals(hash_file('sha256', $root . '/LICENSE'), $hash);
    if ($acceptedLicense === false || $hashMatches === false) {
        throw new DomainException('Leggi e accetta la versione corrente della licenza prima di continuare. Nessuna tabella � stata creata.');
    }
}

function alphanoInstallValidateDatabase(array $in): array
{
    $host = trim((string) ($in['db_host'] ?? ''));
    $name = trim((string) ($in['db_name'] ?? ''));
    $user = trim((string) ($in['db_user'] ?? ''));
    $pass = (string) ($in['db_pass'] ?? '');
    $socket = (string) ($in['db_socket'] ?? '');
    $port = filter_var($in['db_port'] ?? 3306, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $hostOk = preg_match('/^[a-zA-Z0-9_.:-]+$/D', $host) === 1;
    $nameOk = preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $name) === 1;
    $userOk = $user !== '' && strlen($user) <= 100;
    $portOk = $port !== false;
    $socketOk = preg_match('/[;\r\n\x00]/', $socket) !== 1 && ($socket === '' || str_starts_with($socket, '/') === true);
    if ($hostOk === false || $nameOk === false || $userOk === false || $portOk === false || $socketOk === false) {
        throw new DomainException('Parametri del database non validi.');
    }
    return [$host, $name, $user, $pass, $socket, $port];
}

function alphanoInstallValidateAdmin(array $in): array
{
    $admin = (string) ($in['admin_name'] ?? '');
    $password = (string) ($in['admin_password'] ?? '');
    $nameOk = preg_match('/^[A-Za-z]\w{2,19}$/D', $admin) === 1;
    $passwordOk = strlen($password) >= 12 && strlen($password) <= 72;
    $confirmOk = $password === (string) ($in['admin_password_confirm'] ?? '');
    if ($nameOk === false || $passwordOk === false || $confirmOk === false) {
        throw new DomainException('Nome amministratore: 3-20 caratteri. Password: 12-72 caratteri, con conferma uguale.');
    }
    return [$admin, $password];
}

function alphanoInstallValidate(array $in, string $root): array
{
    alphanoInstallAssertFresh($root);
    alphanoInstallAssertRequirements();
    alphanoInstallAssertConsent($in, $root);
    $settings = alphanoValidateSite($in, true);
    [$host, $name, $user, $pass, $socket, $port] = alphanoInstallValidateDatabase($in);
    [$admin, $password] = alphanoInstallValidateAdmin($in);
    return [$settings, $host, $name, $user, $pass, $socket, $port, $admin, $password];
}

function alphanoInstallConnect(string $dsn, string $user, string $pass): PDO
{
    try {
        return new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false]);
    } catch (Throwable) {
        throw new DomainException('Connessione MySQL non riuscita. Verificare host, porta, database, utente e password.');
    }
}

function alphanoInstallCreateSchema(PDO $pdo, string $root, array &$created): void
{
    // The bundled schema contains no data and no delimiters inside string literals.
    foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) file_get_contents($root . '/database/schema.sql')) as $sql) {
        $sql = trim($sql);
        if ($sql === '') {
            continue;
        }
        $pdo->exec($sql);
        if (preg_match('/CREATE TABLE\s+`?([a-z_]+)`?/i', $sql, $m) === 1) {
            $created[] = $m[1];
        }
    }
}

function alphanoInstallSeedSettings(object|array $insert, array $nowContext): void
{
    // no-op placeholder removed
}

function alphanoInstallSeed(PDO $pdo, string $root, array $context): array
{
    $settings = $context['settings'];
    $admin = $context['admin'];
    $password = $context['password'];
    $in = $context['in'];
    $now = $context['now'];
    $mapWritten = false;
    $previousMap = null;
    $insert = static fn (string $table, array $values): int => alphanoSeedInsert($pdo, $table, $values);
    $seed = json_decode((string) file_get_contents($root . '/config/rpg-seed.json'), true, 64, JSON_THROW_ON_ERROR);
    foreach ($seed['stats'] as $s) {
        $insert('rpg_characteristics', ['stat_key' => $s['key'], 'name' => $s['name'], 'description' => $s['description'], 'icon' => $s['icon'], 'position' => $s['position']]);
    }
    foreach ($seed['settings'] as $k => $v) {
        $insert('rpg_settings', ['setting_key' => $k, 'value' => $v]);
    }
    $insert('board_game_settings', ['id' => 1, 'settings_json' => file_get_contents($root . '/config/board-games.json'), 'updated_at' => $now]);
    $insert('chat_work_settings', ['id' => 1, 'settings' => '{}', 'updated_at' => $now]);
    $id = $insert('utenti', ['nome' => $admin, 'password' => password_hash($password, PASSWORD_DEFAULT), 'email' => $settings['support_email'], 'razza' => 0, 'sesso' => 'Maschio', 'etnia' => 0, 'araldica' => 0, 'sindaco' => '0', 'allineamento' => 'NN', 'admin' => '1', 'adminaccademia' => '1', 'adminregole' => '1', 'fatepower' => '1', 'dataregistrazione' => $now, 'posizione' => 'off', 'motivo' => '']);
    $insert('rpg_creation', ['owner_kind' => 'pg', 'owner_id' => $id, 'manual_points' => 1, 'innates_chosen' => 1, 'updated_at' => $now]);
    $insert('rpg_progress', ['owner_kind' => 'pg', 'owner_id' => $id, 'initial_claimed' => 1, 'initial_stats' => '{}', 'trained_stats' => '{}']);
    $insert('game_welcome', ['id' => 1, 'enabled' => 0, 'title' => 'Benvenuto', 'body' => 'La tua avventura comincia qui.']);
    $insert('meteo', ['ora' => 12, 'temperatura' => 18, 'tempo' => 0, 'cielo' => 0, 'vento' => 0]);
    $insert('diritti', ['bacheca' => 'generale', 'all' => '1']);
    $insert('sezioniregole', ['id' => 1, 'nome' => 'Guida al gioco', 'manual_key' => 'guide', 'pos' => 1]);
    $insert('regole', ['sezione' => 1, 'pos' => 1, 'oggetto' => 'Cominciare a giocare', 'manual_key' => 'getting-started', 'spiegazione' => '<h2>Benvenuto</h2><p>Apri la mappa, scegli una citt� e una chat. Scrivi le azioni del tuo personaggio e rispetta gli altri partecipanti. Lo staff pu� personalizzare questa guida dalla gestione dei manuali.</p>', 'summary' => 'Prima guida dimostrativa.', 'ultimamodifica' => $now]);
    $settings['registration_enabled'] = false;
    $settings['initial_race'] = 0;
    $settings['ethnicities_enabled'] = false;
    $settings['organizations_enabled'] = false;
    $settings['corporations_enabled'] = false;
    foreach (['general', 'chats', 'races', 'ethnicities', 'cities', 'organizations', 'corporations', 'appearance', 'rules', 'review'] as $step) {
        $insert('engine_setup_steps', ['step_key' => $step, 'status' => $step === 'general' ? 'completed' : 'pending', 'updated_by' => $id, 'updated_at' => $now]);
    }
    if (($in['sample_data'] ?? '') === '1') {
        require_once __DIR__ . '/demo-data.php';
        $demoMap = alphanoInstallDemoData($pdo, $id, $settings);
        $previousMap = is_file($root . ALPHANO_WORLD_MAP) === true ? file_get_contents($root . ALPHANO_WORLD_MAP) : null;
        alphanoManagedSave('world-map', $demoMap, alphanoManagedRevision('world-map'));
        $mapWritten = true;
    }
    alphanoSettingsWrite($settings);
    return ['mapWritten' => $mapWritten, 'previousMap' => $previousMap];
}

function alphanoInstallAcceptLicense(string $root, array $in, string $admin): void
{
    $acceptance = json_encode(['license_id' => 'AGPL-3.0-only', 'sha256' => $in['license_hash'], 'accepted_at' => gmdate('c'), 'accepted_by' => $admin], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    if (file_put_contents($root . '/private/license-acceptance.json', $acceptance, LOCK_EX) !== strlen($acceptance)) {
        throw new DomainException('Registrazione del consenso non riuscita.');
    }
    chmod($root . '/private/license-acceptance.json', 0600);
}

function alphanoInstallDirectories(string $root): void
{
    foreach (['mail', 'sessions', 'temp'] as $dir) {
        if (is_dir($root . '/private/' . $dir) === false) {
            mkdir($root . '/private/' . $dir, 0700, true);
        }
    }
    foreach (['temp', 'profili/pg', 'uploads/world', 'uploads/equipment', 'uploads/equipment-pending', 'sessione/log'] as $dir) {
        if (is_dir($root . '/' . $dir) === false) {
            mkdir($root . '/' . $dir, 0755, true);
        }
    }
}

function alphanoInstallDropCreatedTables(PDO $pdo, array $created): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (array_reverse($created) as $table) {
        if (preg_match('/^[a-z_][a-z0-9_]*$/D', $table) !== 1) {
            continue;
        }
        $pdo->exec('DROP TABLE `' . $table . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

function alphanoInstallRestoreMap(string $root, bool $mapWritten, $previousMap): void
{
    if ($mapWritten === false) {
        return;
    }
    $mapPath = $root . ALPHANO_WORLD_MAP;
    if ($previousMap === null) {
        if (is_file($mapPath) === true) {
            unlink($mapPath);
        }
        return;
    }
    file_put_contents($mapPath, $previousMap, LOCK_EX);
}

function alphanoInstallRollback(?PDO $pdo, array $created, bool $completed, bool $mapWritten, $previousMap, string $root): void
{
    if ($pdo instanceof PDO && $pdo->inTransaction() === true) {
        $pdo->rollBack();
    }
    if ($completed === false && $pdo instanceof PDO && $created !== []) {
        alphanoInstallDropCreatedTables($pdo, $created);
    }
    if ($completed === false) {
        alphanoInstallRestoreMap($root, $mapWritten, $previousMap);
    }
}

function alphanoInstallAcquireDatabaseLock(PDO $pdo, string $name): void
{
    $lock = $pdo->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute([alphanoLockName('install', $name, $name)]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new DomainException('Il database � gi� in uso da un\'altra installazione.');
    }
}

function alphanoInstallAssertEmptyDatabase(PDO $pdo): void
{
    if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
        throw new DomainException('Il database deve essere completamente vuoto. Nessuna tabella esistente � stata modificata.');
    }
}

function alphanoInstallWriteTempConfig(string $root, array $config): string
{
    $tempConfig = tempnam($root . '/config', 'setup-');
    if ($tempConfig === false) {
        throw new DomainException('Scrittura della configurazione non riuscita.');
    }
    chmod($tempConfig, 0600);
    if (file_put_contents($tempConfig, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false) {
        throw new DomainException('Scrittura della configurazione non riuscita.');
    }
    return $tempConfig;
}

function alphanoInstallActivateConfig(string $root, string $tempConfig): void
{
    if (rename($tempConfig, $root . '/config/local.php') === false) {
        throw new DomainException('Attivazione della configurazione non riuscita.');
    }
}

function alphanoInstallWriteLockAndConsent(string $root, array $in, string $admin): void
{
    file_put_contents($root . ALPHANO_INSTALLED_LOCK, gmdate('c') . "\n", LOCK_EX);
    chmod($root . ALPHANO_INSTALLED_LOCK, 0600);
    alphanoInstallAcceptLicense($root, $in, $admin);
    alphanoInstallDirectories($root);
}

function alphanoInstallCleanupTempConfig($tempConfig, string $root): void
{
    if (is_string($tempConfig) === false || $tempConfig === '' || is_file($tempConfig) === false) {
        return;
    }
    $tempRoot = realpath(dirname($tempConfig));
    $configRoot = realpath($root . '/config');
    if ($tempRoot !== false && $configRoot !== false && $tempRoot === $configRoot) {
        unlink($tempConfig);
    }
}

function alphanoInstallReleaseDatabaseLock(bool $databaseLock, ?PDO $pdo, string $name): void
{
    if ($databaseLock === false || $pdo instanceof PDO === false) {
        return;
    }
    $s = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $s->execute([alphanoLockName('install', $name, $name)]);
}

function alphanoInstall(array $in): void
{
    $root = dirname(__DIR__);
    $guard = fopen($root . '/private/installer.mutex', 'c');
    if ($guard === false || flock($guard, LOCK_EX | LOCK_NB) === false) {
        throw new DomainException('Installazione gi� in corso.');
    }
    $created = [];
    $pdo = null;
    $databaseLock = false;
    $tempConfig = null;
    $completed = false;
    $mapWritten = false;
    $previousMap = null;
    $name = '';
    try {
        [$settings, $host, $name, $user, $pass, $socket, $port, $admin, $password] = alphanoInstallValidate($in, $root);
        $dsn = 'mysql:' . ($socket !== '' ? 'unix_socket=' . $socket : 'host=' . $host . ';port=' . $port) . ';dbname=' . $name . ';charset=utf8mb4';
        $pdo = alphanoInstallConnect($dsn, $user, $pass);
        alphanoInstallAcquireDatabaseLock($pdo, $name);
        $databaseLock = true;
        alphanoInstallAssertEmptyDatabase($pdo);
        $config = ['db_host' => $host, 'db_port' => $port, 'db_socket' => $socket, 'db_db' => $name, 'db_user' => $user, 'db_pass' => $pass, 'base_url' => $settings['base_url']];
        $tempConfig = alphanoInstallWriteTempConfig($root, $config);
        alphanoInstallCreateSchema($pdo, $root, $created);
        $pdo->beginTransaction();
        $now = time();
        $seedResult = alphanoInstallSeed($pdo, $root, ['settings' => $settings, 'admin' => $admin, 'password' => $password, 'in' => $in, 'now' => $now]);
        $mapWritten = $seedResult['mapWritten'];
        $previousMap = $seedResult['previousMap'];
        $pdo->commit();
        alphanoInstallActivateConfig($root, $tempConfig);
        $tempConfig = null;
        $completed = true;
        alphanoInstallWriteLockAndConsent($root, $in, $admin);
    } catch (Throwable $e) {
        alphanoInstallRollback($pdo, $created, $completed, $mapWritten, $previousMap, $root);
        if ($e instanceof DomainException) {
            throw $e;
        }
        error_log('[Alphano setup] ' . $e->getMessage());
        throw new DomainException('Installazione non completata. Le nuove tabelle sono state rimosse; consultare il log PHP e riprovare.');
    } finally {
        alphanoInstallCleanupTempConfig($tempConfig, $root);
        alphanoInstallReleaseDatabaseLock($databaseLock, $pdo, $name);
        flock($guard, LOCK_UN);
        fclose($guard);
    }
}
