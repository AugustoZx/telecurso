<?php
    require_once __DIR__ . '/lib_sessao.php';

    // Limpa todos os dados da sessão
    $_SESSION = [];
    session_destroy();

    header('Location: index.php');
    exit;
?>
