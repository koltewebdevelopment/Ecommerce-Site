<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/conn.php';

$response = array(
	'status' => 'ok',
	'php_version' => PHP_VERSION,
	'd1_connected' => false,
	'tables' => array(),
	'counts' => array(),
	'timestamp' => gmdate('c'),
);

try {
	$d1 = new D1PDO();
	$stmt = $d1->query("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('users','category','products','cart','sales','details') ORDER BY name");
	$tables = array();
	foreach ($stmt as $row) {
		$tables[] = $row['name'];
	}
	$response['d1_connected'] = true;
	$response['tables'] = $tables;

	$catStmt = $d1->query('SELECT COUNT(*) AS cnt FROM category');
	$catRow = $catStmt->fetch();
	$prodStmt = $d1->query('SELECT COUNT(*) AS cnt FROM products');
	$prodRow = $prodStmt->fetch();
	$response['counts'] = array(
		'categories' => isset($catRow['cnt']) ? (int)$catRow['cnt'] : 0,
		'products' => isset($prodRow['cnt']) ? (int)$prodRow['cnt'] : 0,
	);

	http_response_code(200);
} catch (Throwable $e) {
	$response['status'] = 'error';
	$response['error'] = 'Database health check failed';
	error_log('Health check D1 failure: ' . $e->getMessage());
	http_response_code(503);
}

echo json_encode($response);
