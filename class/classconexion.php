<?php
include("timezones_class.php");
require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/errores.php';

pos_error_instalar();

class Db
{
    protected $p;
    protected $dbh;

    public function __construct()
    {
        if (!isset($this->dbh)) {
            date_default_timezone_set(pos_env('APP_TZ', 'America/La_Paz'));
            setlocale(LC_ALL, "es_VE.UTF-8", "es_VE", "esp");

            $dsn = 'mysql:host=' . pos_env('DB_HOST')
                . ';port=' . pos_env('DB_PORT', '3306')
                . ';dbname=' . pos_env('DB_NAME') . ';charset=utf8';
            $this->dbh = new PDO($dsn, pos_env('DB_USER'), pos_env('DB_PASS', ''), [
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8",
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        }
    }

    public function SetNames()
    {
        return $this->dbh->query("SET NAMES 'utf8'");
    }
}
