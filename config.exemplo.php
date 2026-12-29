<?php
/**
 * EXEMPLO de configuração do banco de dados.
 *
 * Copie este arquivo para "config.php" e preencha com os dados do seu
 * MySQL. O config.php verdadeiro NÃO vai para o Git (está no .gitignore),
 * porque contém a senha do banco.
 *
 * Recomendação de segurança: crie um usuário só para o site, com acesso
 * apenas ao banco curso_tele, em vez de usar o root. No phpMyAdmin:
 *
 *   CREATE USER 'telecurso'@'127.0.0.1' IDENTIFIED BY 'SUA_SENHA_FORTE';
 *   GRANT SELECT, INSERT, UPDATE, DELETE ON curso_tele.* TO 'telecurso'@'127.0.0.1';
 *   FLUSH PRIVILEGES;
 */

// ---- Dados da conexão (ajuste conforme o seu MySQL) ----
$dbHost     = '127.0.0.1';
$dbUsername = 'telecurso';
$dbPassword = 'COLOQUE_A_SENHA_AQUI';
$dbName     = 'curso_tele';

// Faz o mysqli lançar exceção em caso de erro, em vez de warning solto.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Variável usada nas demais páginas
    $conexao = mysqli_connect($dbHost, $dbUsername, $dbPassword, $dbName);

    // Charset completo (acentos e emojis)
    mysqli_set_charset($conexao, 'utf8mb4');
} catch (mysqli_sql_exception $e) {
    // Em rede local, mostramos uma mensagem amigável e paramos a execução.
    http_response_code(500);
    die('Não foi possível conectar ao banco de dados. Verifique se o MySQL está ligado.');
}
?>
