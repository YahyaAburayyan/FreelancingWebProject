<?php
// defining the Connection string and the user name and the passwords as constants
define('DBHOST', 'localhost');
define('DBNAME', 'freelance_marketplace');
define('DBUSER', 'root');
define('DBPASS', '');
// making the connection with using PDO , which is the only allowed connection method
function db_connect($dbhost = DBHOST, $dbname = DBNAME , $username = DBUSER, $password = DBPASS){
    try {
        $pdo = new PDO("mysql:host=$dbhost;dbname=$dbname;charset=utf8mb4", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;

    } catch (PDOException $e) {
        die($e->getMessage());
    }
}
?>
