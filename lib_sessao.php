<?php
/**
 * Inicia a sessão com o cookie protegido. Substitui o session_start()
 * das páginas (inclua antes de qualquer saída HTML):
 *
 *   - HttpOnly : o cookie não pode ser lido por JavaScript, o que
 *                dificulta o roubo da sessão por scripts.
 *   - SameSite=Lax : o cookie não é enviado em pedidos vindos de outro
 *                site, reforçando a proteção contra CSRF.
 *   - Secure   : só trafega por HTTPS. Liga sozinho quando o site
 *                estiver em HTTPS; em HTTP local, fica desligado.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}
