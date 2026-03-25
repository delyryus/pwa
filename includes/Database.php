<?php
/**
 * Clase Database
 * Maneja la conexión y operaciones con la base de datos
 */

class Database {
    private static $instance = null;
    private $pdo;
    private $config = array(
        'host' => DB_HOST,
        'dbname' => DB_NAME,
        'username' => DB_USER,
        'password' => DB_PASS,
        'charset' => 'utf8mb4'
    );

    private function __construct() {
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                $this->config['host'],
                $this->config['dbname'],
                $this->config['charset']
            );
            
            $this->pdo = new PDO($dsn, $this->config['username'], $this->config['password'], array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ));
        } catch (PDOException $e) {
            error_log('Database connection error: ' . $e->getMessage());
            throw new Exception('Error de conexion a la base de datos');
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->pdo;
    }

    /**
     * Ejecutar SELECT y retornar todos los resultados
     */
    public function fetchAll($sql, $params = array()) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Ejecutar SELECT y retornar un solo resultado
     */
    public function fetchOne($sql, $params = array()) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /**
     * Ejecutar SELECT y retornar un valor escalar
     */
    public function fetchColumn($sql, $params = array()) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /**
     * Ejecutar INSERT/UPDATE/DELETE
     */
    public function execute($sql, $params = array()) {
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Insertar y retornar el ID generado
     */
    public function insert($table, $data) {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        $this->execute($sql, array_values($data));
        
        return $this->pdo->lastInsertId();
    }

    /**
     * Actualizar registros
     */
    public function update($table, $data, $where, $whereParams = array()) {
        $set = array();
        foreach (array_keys($data) as $column) {
            $set[] = "{$column} = ?";
        }
        $setStr = implode(', ', $set);
        
        $sql = "UPDATE {$table} SET {$setStr} WHERE {$where}";
        $params = array_merge(array_values($data), $whereParams);
        
        return $this->execute($sql, $params);
    }

    /**
     * Eliminar registros
     */
    public function delete($table, $where, $params = array()) {
        $sql = "DELETE FROM {$table} WHERE {$where}";
        return $this->execute($sql, $params);
    }

    /**
     * Ejecutar query directo (para UPDATE complejos, etc)
     */
    public function query($sql, $params = array()) {
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Contar registros
     */
    public function count($table, $where = '1=1', $params = array()) {
        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        return (int) $this->fetchColumn($sql, $params);
    }

    /**
     * Iniciar transaccion
     */
    public function beginTransaction() {
        return $this->pdo->beginTransaction();
    }

    /**
     * Confirmar transaccion
     */
    public function commit() {
        return $this->pdo->commit();
    }

    /**
     * Revertir transaccion
     */
    public function rollBack() {
        return $this->pdo->rollBack();
    }

    /**
     * Escapar identificador (tabla/columna)
     */
    public function escapeIdentifier($identifier) {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    // Prevenir clonacion
    private function __clone() {}
    
    // Prevenir deserializacion
    public function __wakeup() {
        throw new Exception('Cannot unserialize singleton');
    }
}

/**
 * Funcion helper para obtener instancia de DB
 */
function db() {
    return Database::getInstance();
}