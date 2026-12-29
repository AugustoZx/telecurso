<?php
    require_once __DIR__ . '/lib_sessao.php';

    /* -------- Proteção dupla: precisa estar logado E ser admin -------- */
    if (!isset($_SESSION['aluno_id'])) {
        header('Location: index.php');
        exit;
    }
    if (empty($_SESSION['adm']) || (int)$_SESSION['adm'] !== 1) {
        header('Location: dashboard.php');
        exit;
    }

    include_once('config.php');

    /* -------- Formatações auxiliares -------- */
    function fmt_data_br($ts)  { return date('d/m/Y \à\s H:i', strtotime($ts)); }
    function classe_dif($pct) {
        if ($pct === null) return 'semdados';
        if ($pct < 50)     return 'dificil';
        if ($pct < 75)     return 'media';
        return 'facil';
    }

    /* ======================================================================
       DETALHE DE UMA TENTATIVA  (quando a URL tem ?tentativa=ID)
       ====================================================================== */
    $det_tentativa = null;
    $det_respostas = [];
    if (isset($_GET['tentativa'])) {
        $tid = (int) $_GET['tentativa'];

        $q = $conexao->prepare(
            "SELECT qr.id, a.nome, a.user, qr.curso_id AS slug, c.nome AS curso_nome,
                    qr.acertos, qr.total, qr.percentual, qr.aprovado, qr.data
             FROM quiz_resultados qr
             JOIN alunos a ON a.id = qr.aluno_id
             LEFT JOIN cursos c ON c.slug = qr.curso_id
             WHERE qr.id = ?"
        );
        $q->bind_param("i", $tid);
        $q->execute();
        $det_tentativa = $q->get_result()->fetch_assoc();
        $q->close();

        if ($det_tentativa) {
            $q = $conexao->prepare(
                "SELECT p.enunciado, rr.correta, rr.opcao_marcada,
                        om.texto AS marcada_texto, oc.texto AS certa_texto
                 FROM quiz_respostas rr
                 JOIN quiz_perguntas p ON p.id = rr.pergunta_id
                 LEFT JOIN quiz_opcoes om ON om.id = rr.opcao_marcada
                 LEFT JOIN quiz_opcoes oc ON oc.pergunta_id = p.id AND oc.correta = 1
                 WHERE rr.resultado_id = ?
                 ORDER BY p.ordem, p.id"
            );
            $q->bind_param("i", $tid);
            $q->execute();
            $res = $q->get_result();
            while ($r = $res->fetch_assoc()) $det_respostas[] = $r;
            $q->close();
        }
    }

    /* ======================================================================
       DIFICULDADE POR PERGUNTA (turma inteira), agrupada por curso
       ====================================================================== */
    $dificuldade = []; // curso_nome => [ ['enunciado','respostas','acertos','pct'], ... ]
    $sqlDif = "SELECT c.nome AS curso_nome, c.ordem AS curso_ordem, p.enunciado,
                      COUNT(r.id) AS respostas, COALESCE(SUM(r.correta), 0) AS acertos
               FROM quiz_perguntas p
               JOIN cursos c ON c.id = p.curso_id
               LEFT JOIN quiz_respostas r ON r.pergunta_id = p.id
               GROUP BY p.id
               ORDER BY c.ordem, p.ordem, p.id";
    if ($res = $conexao->query($sqlDif)) {
        while ($row = $res->fetch_assoc()) {
            $resp = (int) $row['respostas'];
            $ac   = (int) $row['acertos'];
            $dificuldade[$row['curso_nome']][] = [
                'enunciado' => $row['enunciado'],
                'respostas' => $resp,
                'acertos'   => $ac,
                'pct'       => $resp > 0 ? (int) round($ac / $resp * 100) : null,
            ];
        }
    }
    // Dentro de cada curso: mais difícil primeiro (quem já tem respostas); sem dados por último.
    foreach ($dificuldade as &$lista) {
        usort($lista, function ($a, $b) {
            if ($a['pct'] === null && $b['pct'] === null) return 0;
            if ($a['pct'] === null) return 1;
            if ($b['pct'] === null) return -1;
            return $a['pct'] <=> $b['pct'];
        });
    }
    unset($lista);

    /* ======================================================================
       TENTATIVAS DOS ALUNOS (lista das mais recentes)
       ====================================================================== */
    $tentativas = [];
    $sqlT = "SELECT qr.id, a.nome, a.user, c.nome AS curso_nome,
                    qr.acertos, qr.total, qr.aprovado, qr.data
             FROM quiz_resultados qr
             JOIN alunos a ON a.id = qr.aluno_id
             LEFT JOIN cursos c ON c.slug = qr.curso_id
             ORDER BY qr.data DESC
             LIMIT 300";
    if ($res = $conexao->query($sqlT)) {
        while ($row = $res->fetch_assoc()) $tentativas[] = $row;
    }
    $total_tentativas = count($tentativas);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/app.css?v=<?= filemtime(__DIR__ . '/css/app.css') ?>">
    <link rel="shortcut icon" type="image/png" href="https://salesianossp.org.br/ositaquera/wp-content/uploads/2024/03/wp-favicon-pvi-os-150x150.webp">
    <title>Desempenho nos quizzes</title>

    <style>
        .secao { margin-bottom: 44px; }
        .secao > h2 { font-size: 24px; margin: 0 0 6px; color: var(--azul); }
        .secao > p.sub { margin: 0 0 20px; color: #555; font-size: 16px; }

        .curso-bloco { margin-bottom: 28px; }
        .curso-bloco > h3 { font-size: 19px; margin: 0 0 12px; }

        .perguntas-dif { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
        .perguntas-dif li { background: #fff; border-radius: var(--raio-m); padding: 14px 16px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .pd-topo { display: flex; justify-content: space-between; gap: 16px; align-items: baseline; }
        .pd-enun { font-size: 16px; line-height: 1.4; }
        .pd-pct { font-weight: 800; font-size: 19px; white-space: nowrap; }
        .barra-dif { margin-top: 10px; height: 12px; border-radius: 999px; background: #e9ecf3; overflow: hidden; }
        .barra-dif span { display: block; height: 100%; border-radius: 999px; }
        li.facil   .barra-dif span { background: var(--verde); }
        li.media   .barra-dif span { background: #e0982e; }
        li.dificil .barra-dif span { background: var(--vermelho); }
        li.facil   .pd-pct { color: var(--verde); }
        li.media   .pd-pct { color: #bd7a10; }
        li.dificil .pd-pct { color: var(--vermelho); }
        li.semdados .pd-pct { color: #9aa0ad; font-weight: 700; font-size: 15px; }
        .pd-info { margin-top: 8px; font-size: 14px; color: #6a7180; }

        /* Detalhe de uma tentativa */
        .det { background: #fff; border-radius: var(--raio-g); padding: 22px 24px; margin-bottom: 36px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        .det-cab { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; align-items: center; }
        .det-cab h2 { margin: 0; font-size: 22px; color: var(--azul); }
        .det-nota { font-size: 17px; }
        .det-nota strong { font-size: 23px; }
        .det-quando { margin: 4px 0 18px; color: #6a7180; font-size: 15px; }
        .resp { border-left: 5px solid #ccc; border-radius: 10px; padding: 12px 16px; margin-bottom: 12px; background: var(--azul-suave); }
        .resp.ok  { border-left-color: var(--verde); }
        .resp.nao { border-left-color: var(--vermelho); }
        .resp .enun { font-weight: 600; margin-bottom: 6px; line-height: 1.4; }
        .resp .linha { font-size: 15px; margin: 3px 0; }
        .marc-errada { color: var(--vermelho); font-weight: 600; }
        .marc-certa  { color: var(--verde); font-weight: 600; }
        .tag { display: inline-block; font-size: 13px; font-weight: 700; padding: 2px 10px; border-radius: 999px; margin-left: 4px; }
        .tag.ok  { background: #e2f3e8; color: var(--verde); }
        .tag.nao { background: #fdeaea; color: #9b2226; }

        .pill { display: inline-block; padding: 3px 12px; border-radius: 999px; font-size: 14px; font-weight: 700; }
        .pill.aprov  { background: #e2f3e8; color: var(--verde); }
        .pill.reprov { background: #fdeaea; color: #9b2226; }

        .tabela-wrap { overflow-x: auto; }
        .tabela-desempenho { width: 100%; border-collapse: collapse; background: #fff; border-radius: var(--raio-g); overflow: hidden; }
        .tabela-desempenho th, .tabela-desempenho td { padding: 14px 16px; text-align: left; border-bottom: 1px solid #eef0f4; font-size: 16px; white-space: nowrap; }
        .tabela-desempenho th { background: var(--azul-suave); color: var(--azul); font-size: 14px; text-transform: uppercase; letter-spacing: .03em; }
        .tabela-desempenho tbody tr:hover { background: var(--azul-suave); }
        .tabela-desempenho .nome-aluno { font-weight: 700; color: var(--azul); white-space: normal; }

        @media (max-width: 720px) {
            .tabela-desempenho th, .tabela-desempenho td { padding: 11px 12px; font-size: 15px; }
            .pd-topo { flex-direction: column; gap: 4px; }
        }
    </style>
</head>
<body class="app">

    <?php $pagina = 'desempenho'; include 'menu.php'; ?>

    <main class="pagina">
        <header class="cabecalho entra">
            <div>
                <h1>Desempenho nos quizzes</h1>
                <p>Veja onde a turma tem mais dificuldade e as respostas de cada aluno.</p>
            </div>
        </header>

        <?php /* ---------- Detalhe de uma tentativa ---------- */ ?>
        <?php if (isset($_GET['tentativa'])): ?>
            <?php if (!$det_tentativa): ?>
                <p class="msg-feedback erro" role="alert">Tentativa não encontrada.</p>
                <p><a class="btn claro" href="admin_quiz.php">← Voltar</a></p>
            <?php else: ?>
                <section class="det">
                    <div class="det-cab">
                        <h2><?= htmlspecialchars($det_tentativa['nome'] ?: $det_tentativa['user']) ?> &middot; <?= htmlspecialchars($det_tentativa['curso_nome'] ?? $det_tentativa['slug']) ?></h2>
                        <div class="det-nota">
                            <strong><?= (int) $det_tentativa['acertos'] ?>/<?= (int) $det_tentativa['total'] ?></strong> acertos
                            <?php if ($det_tentativa['aprovado']): ?>
                                <span class="pill aprov">Aprovado</span>
                            <?php else: ?>
                                <span class="pill reprov">Não atingiu a nota</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <p class="det-quando">Respondido em <?= fmt_data_br($det_tentativa['data']) ?>.</p>

                    <?php foreach ($det_respostas as $r): $ok = (int) $r['correta'] === 1; ?>
                        <div class="resp <?= $ok ? 'ok' : 'nao' ?>">
                            <div class="enun">
                                <?= htmlspecialchars($r['enunciado']) ?>
                                <span class="tag <?= $ok ? 'ok' : 'nao' ?>"><?= $ok ? 'Acertou' : 'Errou' ?></span>
                            </div>
                            <?php if ($r['opcao_marcada'] === null): ?>
                                <p class="linha">O aluno deixou esta pergunta <strong>em branco</strong>.</p>
                            <?php else: ?>
                                <p class="linha">Marcou:
                                    <span class="<?= $ok ? 'marc-certa' : 'marc-errada' ?>"><?= htmlspecialchars($r['marcada_texto'] ?? '(opção removida)') ?></span>
                                </p>
                            <?php endif; ?>
                            <?php if (!$ok): ?>
                                <p class="linha">Resposta certa:
                                    <span class="marc-certa"><?= htmlspecialchars($r['certa_texto'] ?? '—') ?></span>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <p style="margin-top: 18px;"><a class="btn claro" href="admin_quiz.php">← Voltar para a lista</a></p>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php /* ---------- Dificuldade por pergunta ---------- */ ?>
        <section class="secao">
            <h2>Dificuldade por pergunta</h2>
            <p class="sub">As perguntas com menor porcentagem de acerto aparecem primeiro &mdash; é onde a turma mais erra.</p>

            <?php if (empty($dificuldade)): ?>
                <p class="vazio">Ainda não há perguntas de quiz cadastradas.</p>
            <?php else: ?>
                <?php foreach ($dificuldade as $curso_nome => $lista): ?>
                    <div class="curso-bloco">
                        <h3><?= htmlspecialchars($curso_nome) ?></h3>
                        <ul class="perguntas-dif">
                            <?php foreach ($lista as $p): ?>
                                <li class="<?= classe_dif($p['pct']) ?>">
                                    <div class="pd-topo">
                                        <span class="pd-enun"><?= htmlspecialchars($p['enunciado']) ?></span>
                                        <span class="pd-pct"><?= $p['pct'] === null ? 'sem dados' : $p['pct'] . '%' ?></span>
                                    </div>
                                    <?php if ($p['pct'] !== null): ?>
                                        <div class="barra-dif"><span style="width: <?= $p['pct'] ?>%"></span></div>
                                        <p class="pd-info"><?= $p['acertos'] ?> de <?= $p['respostas'] ?> acertaram</p>
                                    <?php else: ?>
                                        <p class="pd-info">Nenhum aluno respondeu esta pergunta ainda.</p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <?php /* ---------- Tentativas dos alunos ---------- */ ?>
        <section class="secao">
            <h2>Quizzes respondidos (<?= $total_tentativas ?>)</h2>
            <p class="sub">Cada linha é um quiz enviado por um aluno. Clique em "Ver respostas" para saber o que ele errou.</p>

            <?php if ($total_tentativas === 0): ?>
                <p class="vazio">Nenhum aluno respondeu quiz ainda. Assim que responderem, as tentativas aparecem aqui.</p>
            <?php else: ?>
                <div class="tabela-wrap">
                    <table class="tabela-desempenho">
                        <thead>
                            <tr>
                                <th>Aluno</th>
                                <th>Curso</th>
                                <th>Acertos</th>
                                <th>Situação</th>
                                <th>Quando</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tentativas as $t): ?>
                                <tr>
                                    <td><span class="nome-aluno"><?= htmlspecialchars($t['nome'] ?: $t['user']) ?></span></td>
                                    <td><?= htmlspecialchars($t['curso_nome'] ?? '—') ?></td>
                                    <td><?= (int) $t['acertos'] ?>/<?= (int) $t['total'] ?></td>
                                    <td>
                                        <?php if ($t['aprovado']): ?>
                                            <span class="pill aprov">Aprovado</span>
                                        <?php else: ?>
                                            <span class="pill reprov">Não atingiu</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= fmt_data_br($t['data']) ?></td>
                                    <td><a class="btn-acao" href="admin_quiz.php?tentativa=<?= (int) $t['id'] ?>">Ver respostas</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
