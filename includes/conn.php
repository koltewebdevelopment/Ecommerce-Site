<?php

/**
 * Loads key=value pairs from project root .env if present and not already set.
 */
function loadProjectEnvIfPresent($envPath) {
	if (!is_readable($envPath)) {
		return;
	}
	$lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	if ($lines === false) {
		return;
	}
	foreach ($lines as $line) {
		$trimmed = trim($line);
		if ($trimmed === '' || $trimmed[0] === '#') {
			continue;
		}
		if (strpos($trimmed, '=') === false) {
			continue;
		}
		list($key, $val) = explode('=', $trimmed, 2);
		$key = trim($key);
		$val = trim($val);
		if ($val !== '' && (($val[0] === '"' && substr($val, -1) === '"') || ($val[0] === "'" && substr($val, -1) === "'"))) {
			$val = substr($val, 1, -1);
		}
		if ($key !== '' && getenv($key) === false) {
			putenv($key . '=' . $val);
			$_ENV[$key] = $val;
			$_SERVER[$key] = $val;
		}
	}
}

loadProjectEnvIfPresent(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

/**
 * Helper to resolve application base URL without trailing slash.
 */
function getAppBaseUrl() {
	$configured = getenv('BASE_URL');
	if ($configured !== false && trim($configured) !== '') {
		return rtrim(trim($configured), '/');
	}
	$proto = 'http';
	if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
		$proto = explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0];
	} elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
		$proto = 'https';
	}
	$host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
	return $proto . '://' . $host;
}

class D1PDOStatement implements IteratorAggregate {
	private $pdo;
	private $sql;
	private $rows = array();
	private $cursor = 0;
	private $changes = 0;
	private $boundParams = array();

	public function __construct(D1PDO $pdo, $sql) {
		$this->pdo = $pdo;
		$this->sql = $sql;
	}

	public function bindValue($parameter, $value, $type = PDO::PARAM_STR) {
		$this->boundParams[$parameter] = $value;
		return true;
	}

	public function bindParam($parameter, &$variable, $type = PDO::PARAM_STR) {
		$this->boundParams[$parameter] = &$variable;
		return true;
	}

	public function execute($params = null) {
		$inputParams = ($params !== null) ? $params : $this->boundParams;
		$result = $this->pdo->executeD1($this->sql, $inputParams);
		$this->rows = isset($result['results']) && is_array($result['results']) ? $result['results'] : array();
		$this->cursor = 0;
		$this->changes = isset($result['meta']['changes']) ? (int)$result['meta']['changes'] : count($this->rows);
		return true;
	}

	public function fetch($mode = PDO::FETCH_ASSOC) {
		if (!isset($this->rows[$this->cursor])) {
			return false;
		}
		$row = $this->rows[$this->cursor];
		$this->cursor++;
		if ($mode === PDO::FETCH_NUM) {
			return array_values($row);
		}
		if ($mode === PDO::FETCH_BOTH) {
			return array_merge($row, array_values($row));
		}
		return $row;
	}

	public function fetchAll($mode = PDO::FETCH_ASSOC) {
		$remaining = array_slice($this->rows, $this->cursor);
		$this->cursor = count($this->rows);
		if ($mode === PDO::FETCH_NUM) {
			return array_map('array_values', $remaining);
		}
		return $remaining;
	}

	public function fetchColumn($columnNumber = 0) {
		$row = $this->fetch(PDO::FETCH_NUM);
		if ($row === false) {
			return false;
		}
		return isset($row[$columnNumber]) ? $row[$columnNumber] : false;
	}

	public function rowCount() {
		return $this->changes;
	}

	public function getIterator(): Traversable {
		return new ArrayIterator($this->rows);
	}
}

class D1PDO {
	private $mode; // 'worker' or 'rest'
	private $endpoint;
	private $token;
	private $lastInsertId = 0;
	private $curlHandle = null;

	public function __construct() {
		$workerUrl = getenv('D1_API_URL') ?: '';
		$workerSecret = getenv('D1_API_SECRET') ?: '';
		$accountId = getenv('CLOUDFLARE_ACCOUNT_ID') ?: '';
		$apiToken = getenv('CLOUDFLARE_API_TOKEN') ?: '';
		$databaseId = getenv('D1_DATABASE_ID') ?: '';

		if ($workerUrl !== '' && $workerSecret !== '') {
			$this->mode = 'worker';
			$this->endpoint = $workerUrl;
			$this->token = $workerSecret;
		} elseif ($accountId !== '' && $apiToken !== '' && $databaseId !== '') {
			$this->mode = 'rest';
			$this->endpoint = sprintf(
				'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
				rawurlencode($accountId),
				rawurlencode($databaseId)
			);
			$this->token = $apiToken;
		} else {
			throw new PDOException('Cloudflare D1 credentials are not configured. Set CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_API_TOKEN, and D1_DATABASE_ID (or D1_API_URL and D1_API_SECRET).');
		}
	}

	public function __destruct() {
		if ($this->curlHandle !== null && function_exists('curl_close')) {
			@curl_close($this->curlHandle);
			$this->curlHandle = null;
		}
	}

	public function prepare($sql) {
		return new D1PDOStatement($this, $sql);
	}

	public function query($sql) {
		$stmt = $this->prepare($sql);
		$stmt->execute();
		return $stmt;
	}

	public function exec($sql) {
		$res = $this->executeD1($sql, array());
		return isset($res['meta']['changes']) ? (int)$res['meta']['changes'] : 0;
	}

	public function lastInsertId($name = null) {
		return (string)$this->lastInsertId;
	}

	/**
	 * Translates MySQL-specific date functions used in legacy queries into SQLite equivalents
	 * and converts :named parameters (outside string literals) into positional ? parameters.
	 */
	private function compileSqlAndParams($sql, array $params) {
		// Translate MONTH(expr) and YEAR(expr) outside literals
		$sql = preg_replace('/\bMONTH\s*\(([^)]+)\)/i', "CAST(strftime('%m', $1) AS INTEGER)", $sql);
		$sql = preg_replace('/\bYEAR\s*\(([^)]+)\)/i', "CAST(strftime('%Y', $1) AS INTEGER)", $sql);

		if (empty($params)) {
			return array($sql, array());
		}

		// Check if positional array (0, 1, 2...)
		$isList = array_keys($params) === range(0, count($params) - 1);
		if ($isList) {
			return array($sql, array_map(array($this, 'normalizeParamValue'), $params));
		}

		// Normalize named keys without leading ':'
		$named = array();
		foreach ($params as $k => $v) {
			$cleanKey = ltrim((string)$k, ':');
			$named[$cleanKey] = $v;
		}

		$orderedParams = array();
		$compiledSql = '';
		$len = strlen($sql);
		$i = 0;
		$inSingle = false;
		$inDouble = false;

		while ($i < $len) {
			$ch = $sql[$i];
			if ($ch === "'" && !$inDouble) {
				if ($inSingle && $i + 1 < $len && $sql[$i + 1] === "'") {
					$compiledSql .= "''";
					$i += 2;
					continue;
				}
				$inSingle = !$inSingle;
				$compiledSql .= $ch;
				$i++;
				continue;
			}
			if ($ch === '"' && !$inSingle) {
				$inDouble = !$inDouble;
				$compiledSql .= $ch;
				$i++;
				continue;
			}
			if (!$inSingle && !$inDouble && $ch === ':' && $i + 1 < $len && preg_match('/^[a-zA-Z_]/', $sql[$i + 1])) {
				$j = $i + 1;
				while ($j < $len && preg_match('/^[a-zA-Z0-9_]/', $sql[$j])) {
					$j++;
				}
				$paramName = substr($sql, $i + 1, $j - ($i + 1));
				if (!array_key_exists($paramName, $named)) {
					throw new PDOException("Missing bound parameter ':" . $paramName . "'");
				}
				$orderedParams[] = $this->normalizeParamValue($named[$paramName]);
				$compiledSql .= '?';
				$i = $j;
				continue;
			}
			$compiledSql .= $ch;
			$i++;
		}

		return array($compiledSql, $orderedParams);
	}

	private function normalizeParamValue($value) {
		if (is_bool($value)) {
			return $value ? 1 : 0;
		}
		return $value;
	}

	public function executeD1($sql, array $params = array()) {
		list($compiledSql, $boundValues) = $this->compileSqlAndParams($sql, $params);

		$payload = array('sql' => $compiledSql);
		if (!empty($boundValues)) {
			$payload['params'] = array_values($boundValues);
		}
		$jsonBody = json_encode($payload);
		if ($jsonBody === false) {
			throw new PDOException('Failed to encode D1 query payload.');
		}

		list($statusCode, $rawResponse) = $this->postJson($this->endpoint, $this->token, $jsonBody);

		$decoded = json_decode($rawResponse, true);
		if (!is_array($decoded)) {
			throw new PDOException('Invalid response from Cloudflare D1 (HTTP ' . $statusCode . ').');
		}

		if ($this->mode === 'worker') {
			if (empty($decoded['success'])) {
				$errMsg = isset($decoded['error']) ? $decoded['error'] : 'Cloudflare Worker D1 query failed';
				throw new PDOException($errMsg);
			}
			$entry = isset($decoded['result']) ? $decoded['result'] : $decoded;
		} else {
			if ($statusCode >= 400 || empty($decoded['success'])) {
				$errMsg = 'Cloudflare D1 query error';
				if (!empty($decoded['errors'][0]['message'])) {
					$errMsg = $decoded['errors'][0]['message'];
				}
				throw new PDOException($errMsg);
			}
			$resultsArr = isset($decoded['result']) && is_array($decoded['result']) ? $decoded['result'] : array();
			$entry = isset($resultsArr[0]) ? $resultsArr[0] : array();
		}

		if (isset($entry['meta']['last_row_id']) && (int)$entry['meta']['last_row_id'] > 0 && preg_match('/^\s*INSERT\b/i', $compiledSql)) {
			$this->lastInsertId = (int)$entry['meta']['last_row_id'];
		}

		return $entry;
	}

	private function postJson($url, $bearerToken, $jsonBody) {
		$headers = array(
			'Authorization: Bearer ' . $bearerToken,
			'Content-Type: application/json'
		);

		if (function_exists('curl_init')) {
			if ($this->curlHandle === null) {
				$this->curlHandle = curl_init();
			}
			curl_setopt_array($this->curlHandle, array(
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $jsonBody,
				CURLOPT_HTTPHEADER => $headers,
				CURLOPT_TIMEOUT => 20,
				CURLOPT_CONNECTTIMEOUT => 10,
			));
			$response = curl_exec($this->curlHandle);
			if ($response === false) {
				$err = curl_error($this->curlHandle);
				throw new PDOException('D1 connection error: ' . $err);
			}
			$status = (int)curl_getinfo($this->curlHandle, CURLINFO_HTTP_CODE);
			return array($status, $response);
		}

		$ctx = stream_context_create(array(
			'http' => array(
				'method' => 'POST',
				'header' => implode("\r\n", $headers) . "\r\n",
				'content' => $jsonBody,
				'timeout' => 20,
				'ignore_errors' => true,
			),
		));
		$response = @file_get_contents($url, false, $ctx);
		if ($response === false) {
			throw new PDOException('D1 connection error: unable to reach Cloudflare D1 API.');
		}
		$status = 200;
		if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
			$status = (int)$m[1];
		}
		return array($status, $response);
	}
}

class Database {
	protected $conn;

	public function open() {
		try {
			if ($this->conn === null) {
				$this->conn = new D1PDO();
			}
			return $this->conn;
		} catch (PDOException $e) {
			error_log('Database connection error: ' . $e->getMessage());
			echo "There is some problem in connection: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			return null;
		}
	}

	public function close() {
		$this->conn = null;
	}
}

$pdo = new Database();

?>
