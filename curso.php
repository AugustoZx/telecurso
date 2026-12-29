<?php
    require_once __DIR__ . '/lib_sessao.php';

    /* -------- Proteção: só entra quem está logado -------- */
    if (!isset($_SESSION['aluno_id'])) {
        header('Location: index.php');
        exit;
    }

    include_once('config.php');
    include_once('cursos.php');
    include_once('lib_csrf.php');

    $CURSOS = buscar_cursos_ativos($conexao);

    $aluno_id = $_SESSION['aluno_id'];

    // Progresso do aluno em todos os cursos (usado para o bloqueio sequencial)
    $progresso = buscar_progresso($conexao, $aluno_id);

    /* -------- Ação: marcar aula como concluída (POST) -------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && isset($_POST['concluir'], $_POST['curso'], $_POST['aula'])) {
        csrf_validar();

        $curso_id = $_POST['curso'];
        $aula_num = (int) $_POST['aula'];

        // Bloqueio: não deixa concluir aula de curso que ainda não foi liberado
        if (!curso_liberado($CURSOS, $curso_id, $progresso)) {
            header('Location: dashboard.php?bloqueado=' . urlencode($curso_id));
            exit;
        }

        // Só grava se o curso e a aula realmente existirem
        if (isset($CURSOS[$curso_id]) && $aula_num >= 1
            && $aula_num <= total_aulas($CURSOS, $curso_id)) {

            // INSERT IGNORE evita erro se a aula já estava concluída
            $sql = "INSERT IGNORE INTO aulas_concluidas (aluno_id, curso_id, aula_num)
                    VALUES (?, ?, ?)";
            $stmt = $conexao->prepare($sql);
            $stmt->bind_param("isi", $aluno_id, $curso_id, $aula_num);
            $stmt->execute();
        }

        // Redireciona para a próxima aula, para o quiz (se houver) ou de volta ao painel
        $total = total_aulas($CURSOS, $curso_id);
        if ($aula_num < $total) {
            header('Location: curso.php?curso=' . urlencode($curso_id) . '&aula=' . ($aula_num + 1));
        } elseif (curso_tem_quiz($CURSOS, $curso_id)) {
            header('Location: quiz.php?curso=' . urlencode($curso_id));
        } else {
            header('Location: dashboard.php?concluido=' . urlencode($curso_id));
        }
        exit;
    }

    /* -------- Exibição da aula (GET) -------- */
    $curso_id = $_GET['curso'] ?? '';
    $aula_num = isset($_GET['aula']) ? (int) $_GET['aula'] : 1;

    // Validações
    if (!isset($CURSOS[$curso_id])) {
        header('Location: dashboard.php');
        exit;
    }

    // Bloqueio: curso trancado volta para o painel com aviso
    if (!curso_liberado($CURSOS, $curso_id, $progresso)) {
        header('Location: dashboard.php?bloqueado=' . urlencode($curso_id));
        exit;
    }

    $curso = $CURSOS[$curso_id];
    $total = count($curso['aulas']);
    $sem_aulas = $total === 0;

    $aula = null;
    if (!$sem_aulas) {
        if ($aula_num < 1)      $aula_num = 1;
        if ($aula_num > $total) $aula_num = $total;

        $aula = $curso['aulas'][$aula_num - 1];
    }

    // Descobre quais aulas deste curso o aluno já concluiu (para a lista lateral)
    $feitas = [];
    $sql = "SELECT aula_num FROM aulas_concluidas WHERE aluno_id = ? AND curso_id = ?";
    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("is", $aluno_id, $curso_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($l = $res->fetch_assoc()) {
        $feitas[(int)$l['aula_num']] = true;
    }
    $aula_concluida = isset($feitas[$aula_num]);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400..800&display=swap">
    <link rel="stylesheet" href="css/app.css?v=<?= filemtime(__DIR__ . '/css/app.css') ?>">
    <link rel="shortcut icon" type="imagex/png" href="https://salesianossp.org.br/ositaquera/wp-content/uploads/2024/03/wp-favicon-pvi-os-150x150.webp">
    <title><?= htmlspecialchars($curso['nome']) ?> — Aula <?= $aula_num ?></title>
    <style>
        /* ===================== CAPA DA AULA ===================== */
        .capa { padding: 40px 48px 44px; background-color: var(--azul); color: #dbe4f8; }
        .capa-dentro, .corpo { max-width: 1200px; margin: 0 auto; }
        .capa .voltar { color: #fff; }
        .capa h1 { max-width: 22ch; margin-top: 12px; color: #fff; font-size: clamp(34px, 4.6vw, 58px); font-weight: 800; letter-spacing: -0.03em; }
        .posicao { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; font-size: 19px; }
        .posicao .etiqueta { background-color: var(--verde-claro); color: #1c5c38; }
        .capa .partes { max-width: 640px; margin-top: 30px; }

        /* Quanto da aula já foi lido */
        .leitura { position: sticky; top: 0; z-index: 50; height: 6px; background-color: var(--azul-escuro); }
        .leitura i { display: block; height: 100%; background-color: var(--vermelho); transform: scaleX(0); transform-origin: left; }

        /* ===================== CORPO ===================== */
        .corpo { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 56px; padding: 48px 48px 80px; align-items: start; }

        .folha { padding: 48px 56px; border-radius: var(--raio-g); background-color: #fff; }

        /* O texto vem do editor em admin_cursos.php */
        .aula-texto { max-width: 68ch; font-size: 20px; line-height: 1.7; overflow-wrap: anywhere; }
        .aula-texto > :first-child { margin-top: 0; }
        .aula-texto p { margin-bottom: 20px; }
        .aula-texto p:has(> br:only-child) { display: none; }
        .aula-texto h2, .aula-texto h3, .aula-texto h4 { margin: 44px 0 14px; font-weight: 700; }
        .aula-texto h2 { font-size: 31px; }
        .aula-texto h3 { font-size: 26px; }
        .aula-texto h4 { font-size: 22px; }
        .aula-texto ul, .aula-texto ol { margin: 0 0 24px; padding-left: 1.5em; }
        .aula-texto li { margin-bottom: 10px; padding-left: 6px; }
        .aula-texto li::marker { color: var(--vermelho); font-weight: 700; }
        .aula-texto li[data-list="bullet"] { list-style-type: disc; }
        .aula-texto a { color: var(--azul); font-weight: 600; text-underline-offset: 3px; }
        .aula-texto strong { color: var(--azul); }
        .aula-texto blockquote { margin: 28px 0; padding: 22px 26px; border-radius: var(--raio-m); background-color: var(--azul-claro); color: var(--azul-escuro); font-weight: 500; }
        .aula-texto blockquote > :last-child { margin-bottom: 0; }
        .aula-texto img, .aula-texto video { display: block; max-width: 100%; height: auto; margin: 28px 0; border-radius: var(--raio-m); }
        .aula-texto video { width: 100%; background-color: #000; }

        .acoes { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 14px; margin-top: 48px; padding-top: 32px; border-top: 1px solid var(--linha); }
        .acoes form { margin-left: auto; }

        /* ===================== LISTA DE AULAS ===================== */
        .lista-aulas { position: sticky; top: 30px; }
        .lista-aulas h2 { margin-bottom: 14px; font-size: 21px; font-weight: 700; }
        .btn-lista { display: none; }
        .aulas { max-height: calc(100vh - 110px); overflow-y: auto; list-style: none; }

        .aulas a, .aulas .travada {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 10px 12px;
            border-radius: 14px;
            color: var(--texto);
            font-size: 17px;
            line-height: 1.35;
            text-decoration: none;
            transition: background-color 0.2s;
        }

        .aulas a:hover { background-color: #dfe5f2; }
        .aulas a:focus-visible { outline-offset: -3px; }
        .aulas .travada { color: var(--texto-2); }
        .marca { flex: none; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 50%; background-color: #fff; color: var(--azul); font-size: 16px; font-weight: 700; }
        .marca svg { width: 18px; height: 18px; stroke-width: 2.8; }
        .feita .marca { background-color: var(--verde); color: #fff; }
        .travada .marca { background-color: #dfe3ec; color: var(--texto-2); }
        .aulas .ativa a { background-color: #fff; color: var(--azul); font-weight: 700; }
        .ativa:not(.feita) .marca { background-color: var(--vermelho); color: #fff; }

        @media (max-width: 1100px) {
            .corpo { grid-template-columns: minmax(0, 1fr); gap: 24px; padding: 28px 32px 64px; }
            .capa { padding-inline: 32px; }
            .lista-aulas { position: static; order: -1; }
            .lista-aulas h2 { display: none; }

            .btn-lista { display: flex; align-items: center; justify-content: space-between; width: 100%; padding: 14px 22px; border: none; border-radius: var(--raio-m); background-color: #fff; color: var(--azul); font-weight: 700; cursor: pointer; }
            .btn-lista svg { width: 24px; height: 24px; transition: transform 0.4s var(--suave); }
            .btn-lista[aria-expanded="true"] svg { transform: rotate(180deg); }

            /* Abre e fecha deslizando */
            .aulas-caixa { display: grid; grid-template-rows: 0fr; visibility: hidden; transition: grid-template-rows 0.4s var(--suave), visibility 0.4s; }
            .aberta .aulas-caixa { grid-template-rows: 1fr; visibility: visible; }
            .aulas { min-height: 0; max-height: none; overflow: hidden; }
            .aberta .aulas { padding-top: 10px; }
        }

        @media (max-width: 900px) {
            .topo-logo { padding: 16px 20px; }
            .capa { padding: 26px 20px 30px; }
            .corpo { padding: 18px 12px 40px; }
            .folha { padding: 32px 26px; }
        }

        @media (max-width: 640px) {
            .folha { padding: 28px 20px; border-radius: 22px; }
            .aula-texto { font-size: 19px; }
            .aula-texto h2 { font-size: 27px; }
            .aula-texto h3 { font-size: 24px; }
            .acoes { flex-direction: column-reverse; }
            .acoes form { margin: 0; }
            .acoes .btn { width: 100%; }
        }
    </style>
</head>
<body class="app compacto no-select" data-bloqueios>

    <?php $pagina = ''; include 'menu.php'; ?>

    <?php
        /* Só para exibição: ícones da lista */
        $aulas_ok = aulas_concluidas_todas($CURSOS, $curso_id, $progresso);
        $tem_quiz = curso_tem_quiz($CURSOS, $curso_id);

        $ICONE_OK      = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.5 12.5l4.2 4.2L18.5 8"/></svg>';
        $ICONE_CADEADO = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="11" width="12" height="9" rx="2"/><path d="M9 11V8.5a3 3 0 0 1 6 0V11"/></svg>';
        $SETA          = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
        $SETA_VOLTA    = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>';
    ?>

    <main>
        <header class="capa no-azul">
            <div class="capa-dentro">
                <a class="voltar" href="dashboard.php"><?= $SETA_VOLTA ?> Voltar ao painel</a>
                <?php if ($sem_aulas): ?>
                    <p class="posicao"><?= htmlspecialchars($curso['nome']) ?></p>
                    <h1>As aulas deste módulo ainda não foram publicadas</h1>
                <?php else: ?>
                    <p class="posicao entra">
                        <span><?= htmlspecialchars($curso['nome']) ?>, aula <?= $aula_num ?> de <?= $total ?></span>
                        <?php if ($aula_concluida): ?><span class="etiqueta">Concluída</span><?php endif; ?>
                    </p>
                    <h1 class="entra" style="--i: 1"><?= htmlspecialchars($aula['titulo']) ?></h1>
                    <div class="partes" aria-hidden="true">
                        <?php for ($n = 1; $n <= $total; $n++): ?>
                            <i style="--i: <?= $n ?>" class="<?= $n === $aula_num ? 'atual' : (isset($feitas[$n]) ? 'feita' : '') ?>"></i>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!$sem_aulas): ?>
        <div class="leitura" aria-hidden="true"><i id="leitura"></i></div>
        <?php endif; ?>

        <div class="corpo">
            <article class="folha entra" style="--i: 2">
                <?php if ($sem_aulas): ?>
                    <div class="aula-texto"><p>Volte em breve para começar.</p></div>
                <?php else: ?>
                    <div class="aula-texto">
                        <?php if ($aula['midia_tipo'] === 'imagem' && $aula['midia_arquivo']): ?>
                            <img src="<?= htmlspecialchars($aula['midia_arquivo']) ?>" alt="">
                        <?php elseif ($aula['midia_tipo'] === 'video' && $aula['midia_arquivo']): ?>
                            <video controls>
                                <source src="<?= htmlspecialchars($aula['midia_arquivo']) ?>">
                            </video>
                        <?php endif; ?>
                        <?= $aula['conteudo'] // HTML sanitizado, vindo do painel admin (admin_cursos.php) ?>
                    </div>

                    <div class="acoes">
                        <?php if ($aula_num > 1): ?>
                            <a class="btn claro voltando"
                               href="curso.php?curso=<?= urlencode($curso_id) ?>&amp;aula=<?= $aula_num - 1 ?>"><?= $SETA_VOLTA ?> Aula anterior</a>
                        <?php endif; ?>

                        <!-- Concluir e ir para a próxima -->
                        <form method="POST" action="curso.php"><?php csrf_campo(); ?>
                            <input type="hidden" name="curso" value="<?= htmlspecialchars($curso_id) ?>">
                            <input type="hidden" name="aula" value="<?= $aula_num ?>">
                            <button type="submit" name="concluir" class="btn">
                                <?php if ($aula_num < $total): ?>
                                    <?= $aula_concluida ? 'Próxima aula' : 'Concluir e continuar' ?>
                                <?php elseif ($tem_quiz): ?>
                                    <?= $aula_concluida ? 'Ir para o quiz' : 'Concluir e ir para o quiz' ?>
                                <?php else: ?>
                                    <?= $aula_concluida ? 'Voltar ao painel' : 'Concluir módulo' ?>
                                <?php endif; ?>
                                <?= $SETA ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </article>

            <?php if (!$sem_aulas): ?>
            <aside class="lista-aulas" id="listaCaixa" aria-label="Aulas do módulo">
                <h2>Aulas do módulo</h2>
                <button type="button" class="btn-lista" id="btnLista" aria-expanded="false" aria-controls="listaAulas">
                    <span>Ver todas as aulas</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </button>
                <div class="aulas-caixa">
                <ol class="aulas" id="listaAulas">
                    <?php foreach ($curso['aulas'] as $i => $a):
                        $num = $i + 1;
                        $ok  = isset($feitas[$num]);
                        $ativa = $num === $aula_num;
                    ?>
                        <li class="<?= $ativa ? 'ativa' : '' ?> <?= $ok ? 'feita' : '' ?>">
                            <a href="curso.php?curso=<?= urlencode($curso_id) ?>&amp;aula=<?= $num ?>" <?= $ativa ? 'aria-current="page"' : '' ?>>
                                <span class="marca" aria-hidden="true"><?= $ok ? $ICONE_OK : $num ?></span>
                                <span><?= htmlspecialchars($a['titulo']) ?><?php if ($ok): ?><span class="so-leitor"> (concluída)</span><?php endif; ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($tem_quiz): ?>
                        <li>
                            <?php if ($aulas_ok): ?>
                                <a href="quiz.php?curso=<?= urlencode($curso_id) ?>"><span class="marca" aria-hidden="true">?</span><span>Quiz do módulo</span></a>
                            <?php else: ?>
                                <span class="travada"><span class="marca"><?= $ICONE_CADEADO ?></span><span>Quiz, liberado ao terminar as aulas</span></span>
                            <?php endif; ?>
                        </li>
                    <?php endif; ?>
                </ol>
                </div>
            </aside>
            <?php endif; ?>
        </div>
    </main>

    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        const listaAulas = document.getElementById('listaAulas');
        if (listaAulas) {
            // ===== Lista de aulas: mostra a aula aberta e abre/fecha em telas menores =====
            const ativa = listaAulas.querySelector('.ativa');
            if (ativa) listaAulas.scrollTop = ativa.offsetTop - listaAulas.offsetTop - listaAulas.clientHeight / 2;

            const btnLista = document.getElementById('btnLista');
            btnLista.addEventListener('click', function () {
                const abriu = document.getElementById('listaCaixa').classList.toggle('aberta');
                btnLista.setAttribute('aria-expanded', abriu);
                btnLista.firstElementChild.textContent = abriu ? 'Esconder aulas' : 'Ver todas as aulas';
            });

            // ===== Barra de leitura =====
            const barra = document.getElementById('leitura');
            const texto = document.querySelector('.folha');
            const medir = function () {
                const r = texto.getBoundingClientRect();
                const lido = (innerHeight - r.top) / r.height;
                barra.style.transform = 'scaleX(' + (scrollY < 10 ? 0 : Math.min(1, Math.max(0, lido))) + ')';
            };
            addEventListener('scroll', medir, { passive: true });
            addEventListener('resize', medir);
            medir();
        }
    </script>
</body>
</html>
