<?php
/**
 * Database Connection Class
 * PDO-based database connection with prepared statements
 */

require_once __DIR__ . '/config.php';

class Database
{
    private static $instance = null;
    private $pdo;
    
    private function __construct()
    {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET,
                // Performance optimizations
                PDO::ATTR_TIMEOUT => 5, // 5 second timeout
                PDO::MYSQL_ATTR_COMPRESS => true, // Enable compression
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true, // Buffer results
                PDO::MYSQL_ATTR_LOCAL_INFILE => false, // Disable local file loading
                PDO::ATTR_PERSISTENT => false // Disable persistent connections for now
            ];
            
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            
        } catch (PDOException $e) {
            die('Database connection failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Get database instance (singleton)
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get PDO connection
     */
    public function getConnection()
    {
        return $this->pdo;
    }
    
    /**
     * Execute a query with parameters
     */
    public function query($sql, $params = [])
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            throw new Exception('Query execution failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Execute a query and fetch all results
     */
    public function fetchAll($sql, $params = [])
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Execute a query and fetch single result
     */
    public function fetch($sql, $params = [])
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetch();
    }
    
    /**
     * Execute a query and return row count
     */
    public function rowCount($sql, $params = [])
    {
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Execute a query and return last insert ID
     */
    public function lastInsertId($sql, $params = [])
    {
        $stmt = $this->prepare($sql);
        $stmt->execute($params);
        return $this->pdo->lastInsertId();
    }
    
    /**
     * Prepare a statement
     */
    public function prepare($sql)
    {
        return $this->pdo->prepare($sql);
    }
    
    /**
     * Execute a prepared statement
     */
    public function execute($stmt, $params = [])
    {
        return $stmt->execute($params);
    }
    

    
    /**
     * Begin transaction
     */
    public function beginTransaction()
    {
        return $this->pdo->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit()
    {
        return $this->pdo->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback()
    {
        return $this->pdo->rollback();
    }
    
    /**
     * Check if in transaction
     */
    public function inTransaction()
    {
        return $this->pdo->inTransaction();
    }
    
    /**
     * Escape string for LIKE queries
     */
    public function escapeLike($string)
    {
        return str_replace(['%', '_'], ['\\%', '\\_'], $string);
    }
    
    /**
     * Close connection
     */
    public function close()
    {
        $this->pdo = null;
        self::$instance = null;
    }
}

// Global database instance
$db = Database::getInstance();
?>
