<?php
require __DIR__ . "/app/auth.php";
encerrarSessao();
header("Location: login.php");
exit;
