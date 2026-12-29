<?php
/* ============================================================
   MENU DAS TELAS INTERNAS
   ------------------------------------------------------------
   No computador é uma coluna à esquerda; no celular vira uma
   barra na parte de baixo da tela. Antes de incluir, defina:
     $pagina = 'painel' | 'alunos' | 'conteudo' | '' (nenhuma)
   ============================================================ */
$menu_admin = !empty($_SESSION['adm']) && (int) $_SESSION['adm'] === 1;
$menu_nome  = trim($_SESSION['aluno_nome'] ?? $_SESSION['aluno_user'] ?? 'Aluno');

$menu_itens = [['painel', 'dashboard.php', 'Meu painel',
    '<rect x="3.5" y="3.5" width="7" height="9" rx="2"/><rect x="13.5" y="3.5" width="7" height="5" rx="2"/><rect x="13.5" y="11.5" width="7" height="9" rx="2"/><rect x="3.5" y="15.5" width="7" height="5" rx="2"/>']];
if ($menu_admin) {
    $menu_itens[] = ['alunos', 'admin.php', 'Alunos',
        '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 19.5c.6-3.4 3.1-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><path d="M15.5 4.9a3.5 3.5 0 0 1 0 6.2M18 14.6c1.9.8 3.1 2.5 3.5 4.9"/>'];
    $menu_itens[] = ['conteudo', 'admin_cursos.php', 'Conteúdo',
        '<path d="M12 6.5C10 5 7 4.5 3.5 4.5v13.5c3.5 0 6.5.5 8.5 2 2-1.5 5-2 8.5-2V4.5C17 4.5 14 5 12 6.5zM12 6.5V20"/>'];
    $menu_itens[] = ['desempenho', 'admin_quiz.php', 'Desempenho',
        '<path d="M4 19.5h16M6.5 19.5v-6M12 19.5V8M17.5 19.5v-9"/>'];
}
$menu_itens[] = ['inicio', 'index.php', 'Início',
    '<path d="M3.5 11 12 4l8.5 7M6 9.5V20h12V9.5M10 20v-5.5h4V20"/>'];
?>
<a class="topo-logo" href="dashboard.php"><img src="img/logo.png" alt="Obra Social Dom Bosco, ir para o painel" width="600" height="177"></a>

<nav class="menu" aria-label="Menu principal">
    <a class="menu-logo" href="dashboard.php"><img src="img/logo.png" alt="Obra Social Dom Bosco, ir para o painel" width="600" height="177"></a>
    <ul class="menu-itens">
        <?php foreach ($menu_itens as [$m_id, $m_url, $m_texto, $m_icone]): ?>
            <li>
                <a href="<?= $m_url ?>" <?= ($pagina ?? '') === $m_id ? 'aria-current="page"' : '' ?>>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><?= $m_icone ?></svg>
                    <span><?= $m_texto ?></span>
                </a>
            </li>
        <?php endforeach; ?>
        <li class="menu-sair">
            <a href="logout.php">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M15 8l4 4-4 4M19 12H9.5"/></svg>
                <span>Sair</span>
            </a>
        </li>
    </ul>
    <p class="menu-conta">
        <span class="avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($menu_nome, 0, 1))) ?></span>
        <span><?= htmlspecialchars($menu_nome) ?></span>
    </p>
</nav>
