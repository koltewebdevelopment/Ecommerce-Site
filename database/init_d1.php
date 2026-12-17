<?php
/**
 * Idempotent Cloudflare D1 Database Initializer
 * - Creates tables and indexes from database/d1_schema.sql
 * - Seeds initial catalog records from database/d1_seed.sql
 * - Optionally creates an Admin account if ADMIN_EMAIL & ADMIN_PASSWORD are set
 *
 * Usage (CLI): php database/init_d1.php
 */

require_once dirname(__DIR__) . '/includes/conn.php';

function splitSqlStatements($sql) {
	$statements = array();
	$current = '';
	$len = strlen($sql);
	$inSingle = false;
	$inDouble = false;
	$inLineComment = false;

	for ($i = 0; $i < $len; $i++) {
		$ch = $sql[$i];
		$next = ($i + 1 < $len) ? $sql[$i + 1] : '';

		if ($inLineComment) {
			if ($ch === "\n") {
				$inLineComment = false;
			}
			continue;
		}

		if (!$inSingle && !$inDouble && $ch === '-' && $next === '-') {
			$inLineComment = true;
			$i++;
			continue;
		}

		if ($ch === "'" && !$inDouble) {
			if ($inSingle && $next === "'") {
				$current .= "''";
				$i++;
				continue;
			}
			$inSingle = !$inSingle;
			$current .= $ch;
			continue;
		}

		if ($ch === '"' && !$inSingle) {
			$inDouble = !$inDouble;
			$current .= $ch;
			continue;
		}

		if (!$inSingle && !$inDouble && $ch === ';') {
			$trimmed = trim($current);
			if ($trimmed !== '') {
				$statements[] = $trimmed;
			}
			$current = '';
			continue;
		}

		$current .= $ch;
	}

	$trimmed = trim($current);
	if ($trimmed !== '') {
		$statements[] = $trimmed;
	}

	return $statements;
}

if (php_sapi_name() !== 'cli') {
	http_response_code(403);
	echo 'This initialization script must be run from the CLI.';
	exit(1);
}

try {
	$d1 = new D1PDO();

	$schemaSql = file_get_contents(__DIR__ . '/d1_schema.sql');
	if ($schemaSql === false) {
		throw new RuntimeException('Unable to read database/d1_schema.sql');
	}
	foreach (splitSqlStatements($schemaSql) as $stmt) {
		$d1->exec($stmt);
	}
	echo "[OK] D1 schema and indexes applied.\n";

	$seedSql = file_get_contents(__DIR__ . '/d1_seed.sql');
	if ($seedSql === false) {
		throw new RuntimeException('Unable to read database/d1_seed.sql');
	}
	foreach (splitSqlStatements($seedSql) as $stmt) {
		$d1->exec($stmt);
	}
	echo "[OK] D1 initial catalog seed applied.\n";

	$adminEmail = trim((string)(getenv('ADMIN_EMAIL') ?: ''));
	$adminPassword = (string)(getenv('ADMIN_PASSWORD') ?: '');

	if ($adminEmail !== '' && $adminPassword !== '') {
		$checkStmt = $d1->prepare('SELECT id FROM users WHERE email = :email');
		$checkStmt->execute(array('email' => $adminEmail));
		$existing = $checkStmt->fetch();

		if ($existing) {
			echo "[OK] Admin account already exists for {$adminEmail} (no duplicate created).\n";
		} else {
			$hash = password_hash($adminPassword, PASSWORD_DEFAULT);
			$now = date('Y-m-d');
			$insertStmt = $d1->prepare(
				'INSERT INTO users (email, password, type, firstname, lastname, status, created_on) VALUES (:email, :password, :type, :firstname, :lastname, :status, :created_on)'
			);
			$insertStmt->execute(array(
				'email' => $adminEmail,
				'password' => $hash,
				'type' => 1,
				'firstname' => 'Site',
				'lastname' => 'Admin',
				'status' => 1,
				'created_on' => $now,
			));
			echo "[OK] Admin account created for {$adminEmail}.\n";
		}
	} else {
		echo "[INFO] ADMIN_EMAIL / ADMIN_PASSWORD not set; skipping admin creation.\n";
	}

	exit(0);
} catch (Throwable $e) {
	fwrite(STDERR, '[ERROR] D1 initialization failed: ' . $e->getMessage() . "\n");
	exit(1);
}
