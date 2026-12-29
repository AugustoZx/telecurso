<?php
/**
 * Proteção contra CSRF (pedidos forjados por outro site).
 *
 * Cada sessão ganha um token secreto. Todo formulário que executa uma
 * ação (POST) precisa reenviar esse token; quem não o tiver é recusado.
 * Isso impede que um site externo faça o navegador do admin executar
 * ações sem querer (cadastrar, excluir, resetar senha, etc.).
 *
 * Inclua este arquivo DEPOIS de session_start().
 *   - csrf_campo()   : imprime o campo escondido dentro do <form>
 *   - csrf_validar() : confere o token no início de cada ação POST
 */

/** Devolve o token da sessão, criando-o na primeira vez. */
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Imprime o campo escondido com o token, para colocar dentro de um <form>. */
function csrf_campo() {
    echo '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

/**
 * Confere o token de um pedido POST. Aceita tanto o campo do formulário
 * quanto o cabeçalho X-CSRF-Token (usado pelo upload de imagem do editor).
 * Se não bater, responde 403 e encerra.
 */
function csrf_validar() {
    $enviado = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(403);
        exit('Requisição inválida. Recarregue a página e tente novamente.');
    }
}
