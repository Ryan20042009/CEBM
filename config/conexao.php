<?php
require_once dirname(__DIR__) . "/app/erros.php";

ini_set("display_errors", "0");
set_exception_handler("tratarErroInesperado");
verificarRequisicao();

$host = "localhost";
$banco = "barao";
$usuario = "root";
$senha = "";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$banco;charset=utf8",
        $usuario,
        $senha,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    registrarErro($e);
    erroHttp(503);
}
