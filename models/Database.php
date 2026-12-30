<?php
require_once __DIR__ . '/../config.php';

class Database {
    protected $db;

    public function __construct() {
        global $mysqli;
        $this->db = $mysqli;
    }

    public function query($sql, $params = []) {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            error_log('[FishCool SQL Prepare] ' . $this->db->error . ' | Query: ' . $sql);
            throw new RuntimeException(IS_PROD ? 'A database error occurred. Please try again.' : 'SQL prepare failed: ' . $this->db->error);
        }
        if (!empty($params)) {
            $types = '';
            $references = [];
            foreach ($params as $key => $p) {
                if (is_int($p)) $types .= 'i';
                elseif (is_float($p)) $types .= 'd';
                else $types .= 's';
                $references[$key] = &$params[$key];
            }
            $stmt->bind_param($types, ...$references);
        }
        if (!$stmt->execute()) {
            error_log('[FishCool SQL Exec] ' . $stmt->error . ' | Query: ' . $sql);
            throw new RuntimeException(IS_PROD ? 'Unable to complete database operation.' : 'SQL execution failed: ' . $stmt->error);
        }
        return $stmt;
    }

    public function getResult($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->get_result();
    }

    public function fetchAll($sql, $params = []) {
        $result = $this->getResult($sql, $params);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function fetchOne($sql, $params = []) {
        $result = $this->getResult($sql, $params);
        return $result->fetch_assoc();
    }

    public function insert($sql, $params = []) {
        $this->query($sql, $params);
        return $this->db->insert_id;
    }

    public function update($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->affected_rows;
    }

    public function delete($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->affected_rows;
    }

    public function escape($value) {
        return $this->db->real_escape_string($value);
    }
}
