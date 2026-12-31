<?php
// classes/Database.php

class Database {
    private static $instance = null;
    private $conn;
    
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            $this->conn = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Technische Details nur ins Fehlerprotokoll, nicht an den Besucher
            error_log("Syncopa: Datenbankverbindung fehlgeschlagen: " . $e->getMessage());
            if (PHP_SAPI === 'cli') die("Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . "\n");
            http_response_code(503);
            die("Die Datenbank ist gerade nicht erreichbar. Bitte später noch einmal versuchen.");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    public function query($sql, $params = []) {
        try {
            // Protokoll (wer hat was gemacht): Name eines zu löschenden Datensatzes vorher sichern, Änderung danach merken
            $name = Protokoll::vorher($sql, $params);
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            Protokoll::merken($sql, $params, $stmt, $name);
            return $stmt;
        } catch (PDOException $e) {
            error_log("Datenbankfehler: " . $e->getMessage());
            throw $e;
        }
    }
    
    public function fetchAll($sql, $params = []) {
        return $this->query($sql, $params)->fetchAll();
    }
    
    public function fetchOne($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }
    
    public function execute($sql, $params = []) {
        return $this->query($sql, $params);
    }
    
    public function lastInsertId() {
        return $this->conn->lastInsertId();
    }
    
    public function beginTransaction() {
        Protokoll::transaktionBeginnt();
        return $this->conn->beginTransaction();
    }
    
    public function commit() {
        Protokoll::transaktionEndet(false);
        return $this->conn->commit();
    }
    
    public function rollback() {
        Protokoll::transaktionEndet(true);
        return $this->conn->rollBack();
    }
}
