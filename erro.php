<?php
require_once __DIR__ . "/app/erros.php";

$codigo = filter_var($_GET["codigo"] ?? ($_SERVER["REDIRECT_STATUS"] ?? 404), FILTER_VALIDATE_INT);
erroHttp($codigo ?: 404);
