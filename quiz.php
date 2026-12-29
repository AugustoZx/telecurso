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

    $CURSOS    = buscar_cursos_ativos($conexao);
    $aluno_id  = $_SESSION['aluno_id'];
    $progresso = buscar_progresso($conexao, $aluno_id);

    // Curso vindo tanto do GET quanto do POST
    $curso_id = $_POST['curso'] ?? $_GET['curso'] ?? '';

    /* -------- Validações -------- */
    if (!isset($CURSOS[$curso_id]) || !curso_tem_quiz($CURSOS, $curso_id)) {
        header('Location: dashboard.php');
        exit;
    }
    if (!curso_liberado($CURSOS, $curso_id, $progresso)) {
        header('Location: dashboard.php?bloqueado=' . urlencode($curso_id));
        exit;
    }
    if (!aulas_concluidas_todas($CURSOS, $curso_id, $progresso)) {
        header('Location: curso.php?curso=' . urlencode($curso_id) . '&aula=1');
        exit;
    }

    $curso      = $CURSOS[$curso_id];
    $perguntas  = $curso['quiz'];
    $total      = count($perguntas);
    $nota_minima = $curso['nota_minima_quiz'];

    $resultado = null; // preenchido após enviar as respostas

    /* -------- Correção do quiz (POST) -------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_quiz'])) {
        csrf_validar();

        $respostas = $_POST['resp'] ?? []; // resp[pergunta_id] = opcao_id
        $acertos   = 0;
        $detalhe   = []; // pergunta_id => ['marcada'=>opcao_id, 'certa'=>opcao_id, 'ok'=>bool]

        foreach ($perguntas as $p) {
            $pid     = $p['id'];
            $marcada = isset($respostas[$pid]) ? (int) $respostas[$pid] : null;
            $certa   = $p['correta_id'];
            $ok      = ($marcada !== null && $marcada === $certa);
            if ($ok) $acertos++;
            $detalhe[$pid] = ['marcada' => $marcada, 'certa' => $certa, 'ok' => $ok];
        }

        $percentual = $total > 0 ? round(($acertos / $total) * 100, 2) : 0;
        $aprovado   = $percentual >= $nota_minima ? 1 : 0;

        // Salva a tentativa (mantém histórico; o desbloqueio usa a MELHOR nota)
        $sql = "INSERT INTO quiz_resultados (aluno_id, curso_id, acertos, total, percentual, aprovado)
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("isiidi", $aluno_id, $curso_id, $acertos, $total, $percentual, $aprovado);
        $stmt->execute();

        // Guarda cada resposta individual, para o painel de desempenho do admin
        // (quais perguntas o aluno errou/acertou e onde a turma tem dificuldade).
        $resultado_id = $conexao->insert_id;
        if ($resultado_id > 0) {
            $sql_resp = "INSERT INTO quiz_respostas (resultado_id, pergunta_id, opcao_marcada, correta)
                         VALUES (?, ?, ?, ?)";
            $stmt_resp = $conexao->prepare($sql_resp);
            foreach ($detalhe as $pid => $d) {
                $pid_i   = (int) $pid;
                $marcada = $d['marcada']; // pode ser null, se o aluno deixou em branco
                $ok      = $d['ok'] ? 1 : 0;
                $stmt_resp->bind_param("iiii", $resultado_id, $pid_i, $marcada, $ok);
                $stmt_resp->execute();
            }
            $stmt_resp->close();
        }

        $resultado = [
            'acertos'    => $acertos,
            'total'      => $total,
            'percentual' => $percentual,
            'aprovado'   => $aprovado,
            'detalhe'    => $detalhe,
        ];
    }

    /* -------- Sorteio: perguntas e opções em nova ordem a cada tentativa --------
       A correção usa os ids, então a ordem na tela não interfere na nota. */
    if ($resultado === null) {
        shuffle($perguntas);
        foreach ($perguntas as &$p) shuffle($p['opcoes']);
        unset($p);
    }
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
    <title>Quiz — <?= htmlspecialchars($curso['nome']) ?></title>
    <style>
        .quiz { max-width: 860px; margin: 0 auto; padding: 30px 32px 72px; }
        .quiz-topo { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 24px; margin-bottom: 8px; }
        .quiz-topo h1 { font-size: 30px; font-weight: 800; }

        /* ----- Bolinhas: uma por pergunta ----- */
        .trilho { display: none; gap: 8px; margin-bottom: 14px; list-style: none; }
        .com-passos .trilho { display: flex; }
        .trilho li { flex: 1; }

        .trilho button { display: block; width: 100%; padding: 16px 0; border: none; background: none; cursor: pointer; }
        .trilho button::before { content: ""; display: block; height: 10px; border-radius: 5px; background-color: #cbd3e4; transition: background-color 0.3s, transform 0.3s var(--suave); }
        .trilho button.respondida::before { background-color: var(--azul); }
        .trilho button[aria-current]::before { background-color: var(--vermelho); transform: scaleY(1.5); }
        .trilho button:hover::before { transform: scaleY(1.5); }

        /* ----- Pergunta ----- */
        .pergunta { min-width: 0; margin-bottom: 24px; padding: 34px 40px 38px; border: none; border-radius: var(--raio-g); background-color: #fff; }
        .com-passos .pergunta { display: none; margin-bottom: 0; }
        .com-passos .pergunta.visivel { display: block; animation: da-direita 0.45s var(--suave) both; }
        .com-passos .pergunta.visivel.voltando { animation-name: da-esquerda; }
        @keyframes da-direita { from { opacity: 0; transform: translateX(56px); } }
        @keyframes da-esquerda { from { opacity: 0; transform: translateX(-56px); } }

        .enunciado { float: left; width: 100%; margin-bottom: 16px; color: var(--azul); font-size: clamp(24px, 3vw, 32px); font-weight: 700; line-height: 1.25; letter-spacing: -0.02em; text-wrap: balance; }
        .enunciado:focus { outline: none; }
        .enunciado + * { clear: both; }

        .opcao {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-top: 12px;
            padding: 15px 20px;
            border-radius: var(--raio-m);
            background-color: var(--azul-suave);
            font-size: 20px;
            line-height: 1.4;
            transition: background-color 0.2s, color 0.2s, transform 0.3s var(--suave);
        }

        label.opcao { cursor: pointer; }
        label.opcao:hover { background-color: #dde6fa; transform: translateX(6px); }
        label.opcao:has(:checked) { background-color: var(--azul); color: #fff; font-weight: 600; }
        label.opcao:has(:focus-visible) { outline: 3px solid var(--vermelho); outline-offset: 3px; }

        .opcao input {
            flex: none;
            appearance: none;
            width: 28px;
            height: 28px;
            border: 2px solid #8d9bbd;
            border-radius: 50%;
            background-color: #fff;
            outline: none;
            cursor: pointer;
            transition: border-width 0.25s var(--suave);
        }

        .opcao input:checked { border: 9px solid var(--vermelho); }

        .acoes { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 22px; }
        .com-passos .acoes { justify-content: space-between; }
        .com-passos .acoes .btn[hidden], .passo-btn { display: none; }
        .com-passos .passo-btn { display: inline-flex; }
        .com-passos .passo-btn.oculto { visibility: hidden; }
        .aviso-falta:not(:empty) { margin-top: 16px; padding: 12px 20px; border-radius: var(--raio-p); background-color: #fdeaea; color: #9b2226; font-weight: 700; animation: tremer 0.4s; }

        /* ===================== RESULTADO ===================== */
        .nota {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            gap: 48px;
            align-items: center;
            padding: 52px;
            border-radius: var(--raio-g);
            background-color: var(--azul);
            color: #dbe4f8;
        }

        .nota .anel { width: 210px; --miolo: var(--azul); --trilho: var(--azul-escuro); color: #fff; }
        .nota .anel strong { font-size: 50px; }
        .nota h1 { color: #fff; font-size: clamp(32px, 4.4vw, 48px); font-weight: 800; }
        .nota p { margin-top: 12px; font-size: 19px; }
        .nota p strong { color: #fff; }
        .nota .acoes .claro { background-color: var(--azul-escuro); color: #fff; }
        .nota .acoes .claro:hover { background-color: #fff; color: var(--azul); }

        .revisao-titulo { margin: 56px 0 20px; font-size: 30px; font-weight: 800; }
        .revisao { padding: 32px 36px; }
        .revisao .enunciado { margin-bottom: 14px; font-size: 23px; }
        .revisao .opcao { padding: 14px 18px; font-size: 18px; }
        .marca { flex: none; width: 28px; height: 28px; }
        .certa { background-color: var(--verde-claro); color: #1c5c38; font-weight: 600; }
        .errada { background-color: #fdeaea; color: #9b2226; }
        .tag { margin-left: auto; font-size: 16px; font-weight: 700; text-align: right; }

        @media (max-width: 640px) {
            .quiz { padding: 24px 16px 40px; }
            .trilho { gap: 5px; margin-bottom: 14px; }
            .pergunta, .revisao { padding: 28px 20px; border-radius: 22px; }
            .opcao { gap: 14px; padding: 16px; font-size: 18px; }
            .acoes .btn { flex: 1; padding-inline: 18px; }
            .com-passos .passo-btn.oculto { display: none; }
            .nota { grid-template-columns: minmax(0, 1fr); gap: 28px; padding: 32px 24px; }
            .nota .anel { width: 168px; }
            .nota .acoes .btn { flex-basis: 100%; }
        }
    </style>
</head>
<body class="app compacto no-select" data-bloqueios>

    <?php $pagina = ''; include 'menu.php'; ?>

    <?php
        /* Só para exibição */
        $url_aulas  = 'curso.php?curso=' . urlencode($curso_id) . '&amp;aula=1';
        $ICONE_OK   = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.5 12.5l4.2 4.2L18.5 8"/></svg>';
        $ICONE_X    = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17"/></svg>';
        $SETA       = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
        $SETA_VOLTA = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>';

        // Módulo seguinte na trilha (null se este for o último)
        $ordem        = array_keys($CURSOS);
        $id_proximo   = $ordem[array_search($curso_id, $ordem, true) + 1] ?? null;
        $nome_proximo = $id_proximo !== null ? $CURSOS[$id_proximo]['nome'] : null;
    ?>

    <main class="quiz" id="quiz">

        <?php if ($resultado === null): ?>

            <!-- ================= FORMULÁRIO DO QUIZ =================
                 Uma pergunta por vez. Sem JavaScript, todas aparecem na mesma página. -->
            <a class="voltar" href="<?= $url_aulas ?>"><?= $SETA_VOLTA ?> Voltar às aulas</a>
            <header class="quiz-topo entra">
                <h1>Quiz: <?= htmlspecialchars($curso['nome']) ?></h1>
                <p><span id="textoRespondidas" role="status">0 de <?= $total ?> respondidas</span>. Nota para passar: <strong><?= $nota_minima ?>%</strong></p>
            </header>

            <ol class="trilho" id="trilho" aria-label="Perguntas">
                <?php for ($n = 1; $n <= $total; $n++): ?>
                    <li><button type="button" aria-label="Pergunta <?= $n ?>"></button></li>
                <?php endfor; ?>
            </ol>

            <form method="POST" action="quiz.php" id="form-quiz" autocomplete="off"><?php csrf_campo(); ?>
                <input type="hidden" name="curso" value="<?= htmlspecialchars($curso_id) ?>">

                <?php foreach ($perguntas as $i => $p): ?>
                    <fieldset class="pergunta">
                        <legend class="enunciado" tabindex="-1"><?= ($i + 1) ?>. <?= htmlspecialchars($p['pergunta']) ?></legend>
                        <?php foreach ($p['opcoes'] as $opcao): ?>
                            <label class="opcao">
                                <input type="radio" name="resp[<?= $p['id'] ?>]" value="<?= $opcao['id'] ?>" required>
                                <span><?= htmlspecialchars($opcao['texto']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>

                <p class="aviso-falta" id="avisoFalta" role="alert"></p>

                <div class="acoes">
                    <button type="button" class="btn claro voltando passo-btn" id="btnAnterior"><?= $SETA_VOLTA ?> Anterior</button>
                    <button type="button" class="btn passo-btn" id="btnProxima">Próxima <?= $SETA ?></button>
                    <button type="submit" name="enviar_quiz" class="btn" id="btnEnviar">Enviar respostas</button>
                </div>
            </form>

        <?php else: ?>

            <!-- ================= RESULTADO ================= -->
            <?php $aprovado = $resultado['aprovado'] === 1; ?>
            <a class="voltar" href="dashboard.php"><?= $SETA_VOLTA ?> Voltar ao painel</a>

            <section class="nota no-azul entra">
                <div class="anel" style="--valor: <?= $resultado['percentual'] ?>; --cor: <?= $aprovado ? '#6fd39b' : 'var(--vermelho)' ?>">
                    <strong data-contar><?= rtrim(rtrim(number_format($resultado['percentual'], 2, ',', ''), '0'), ',') ?>%</strong>
                </div>
                <div>
                    <h1><?= $aprovado ? 'Parabéns, você foi aprovado!' : 'Ainda não foi dessa vez' ?></h1>
                    <p>
                        Você acertou <strong><?= $resultado['acertos'] ?> de <?= $resultado['total'] ?></strong> <?= $resultado['total'] === 1 ? 'pergunta' : 'perguntas' ?>.
                        Nota para passar: <strong><?= $nota_minima ?>%</strong>
                    </p>
                    <p>
                        <?php if ($aprovado && $nome_proximo !== null): ?>
                            O módulo <strong><?= htmlspecialchars($nome_proximo) ?></strong> já está liberado no seu painel.
                        <?php elseif ($aprovado): ?>
                            Este era o último módulo da trilha.
                        <?php else: ?>
                            Revise as aulas e tente novamente, quantas vezes precisar.
                            As respostas certas aparecem quando você passar.
                        <?php endif; ?>
                    </p>
                    <div class="acoes">
                        <?php if ($aprovado): ?>
                            <a class="btn" href="dashboard.php?concluido=<?= urlencode($curso_id) ?>">Ir para o painel <?= $SETA ?></a>
                        <?php else: ?>
                            <a class="btn" href="quiz.php?curso=<?= urlencode($curso_id) ?>">Refazer o quiz</a>
                            <a class="btn claro" href="<?= $url_aulas ?>">Revisar as aulas</a>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Revisão com o gabarito: só para quem passou -->
            <?php if ($aprovado): ?>
            <h2 class="revisao-titulo">Suas respostas</h2>
            <?php foreach ($perguntas as $i => $p):
                $d = $resultado['detalhe'][$p['id']];
            ?>
                <section class="pergunta revisao">
                    <h3 class="enunciado"><?= ($i + 1) ?>. <?= htmlspecialchars($p['pergunta']) ?></h3>
                    <?php foreach ($p['opcoes'] as $opcao):
                        $certa  = $opcao['id'] === $d['certa'];
                        $errada = $opcao['id'] === $d['marcada'] && !$d['ok'];
                    ?>
                        <div class="opcao <?= $certa ? 'certa' : ($errada ? 'errada' : '') ?>">
                            <span class="marca"><?= $certa ? $ICONE_OK : ($errada ? $ICONE_X : '') ?></span>
                            <span><?= htmlspecialchars($opcao['texto']) ?></span>
                            <?php if ($certa): ?>
                                <span class="tag"><?= $d['ok'] ? 'Você acertou' : 'Resposta certa' ?></span>
                            <?php elseif ($errada): ?>
                                <span class="tag">Sua resposta</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
            <?php endif; ?>

        <?php endif; ?>
    </main>

    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        // ===== Uma pergunta por vez =====
        const formQuiz = document.getElementById('form-quiz');
        if (formQuiz) {
            const perguntas = Array.from(formQuiz.querySelectorAll('.pergunta'));
            const pontos = document.querySelectorAll('#trilho button');
            const btnAnterior = document.getElementById('btnAnterior');
            const btnProxima = document.getElementById('btnProxima');
            const btnEnviar = document.getElementById('btnEnviar');
            const avisoFalta = document.getElementById('avisoFalta');
            let atual = 0;

            const respondida = function (p) { return !!p.querySelector('input:checked'); };

            function atualizar() {
                let n = 0;
                perguntas.forEach(function (p, i) {
                    const ok = respondida(p);
                    if (ok) n++;
                    pontos[i].classList.toggle('respondida', ok);
                    pontos[i].setAttribute('aria-label', 'Pergunta ' + (i + 1) + (ok ? ', respondida' : ', sem resposta'));
                });
                document.getElementById('textoRespondidas').textContent = n + ' de ' + perguntas.length + ' respondidas';
            }

            function mostrar(i, focar) {
                const voltando = i < atual;
                atual = i;
                perguntas.forEach(function (p, k) {
                    p.classList.toggle('visivel', k === i);
                    p.classList.toggle('voltando', voltando);
                    if (k === i) pontos[k].setAttribute('aria-current', 'step');
                    else pontos[k].removeAttribute('aria-current');
                });
                const ultima = i === perguntas.length - 1;
                btnAnterior.classList.toggle('oculto', i === 0);
                btnProxima.hidden = ultima;
                btnEnviar.hidden = !ultima;
                avisoFalta.textContent = '';
                if (focar) {
                    perguntas[i].querySelector('.enunciado').focus({ preventScroll: true });
                    if (document.getElementById('quiz').getBoundingClientRect().top < -80) scrollTo(0, 0);
                }
            }

            function avancar() {
                if (!respondida(perguntas[atual])) {
                    avisoFalta.textContent = 'Escolha uma resposta para continuar.';
                    return;
                }
                mostrar(atual + 1, true);
            }

            document.getElementById('quiz').classList.add('com-passos');
            formQuiz.noValidate = true; // a conferência é feita abaixo, pergunta por pergunta

            btnAnterior.addEventListener('click', function () { mostrar(atual - 1, true); });
            btnProxima.addEventListener('click', avancar);
            pontos.forEach(function (ponto, i) {
                ponto.addEventListener('click', function () { mostrar(i, true); });
            });
            formQuiz.addEventListener('change', function () {
                avisoFalta.textContent = '';
                atualizar();
            });

            formQuiz.addEventListener('submit', function (e) {
                // Enter no meio do quiz passa para a próxima em vez de enviar
                if (atual < perguntas.length - 1) {
                    e.preventDefault();
                    avancar();
                    return;
                }
                const falta = perguntas.findIndex(function (p) { return !respondida(p); });
                if (falta !== -1) {
                    e.preventDefault();
                    mostrar(falta, true);
                    avisoFalta.textContent = 'Falta responder esta pergunta antes de enviar.';
                }
            });

            mostrar(0, false);
            // Se a página voltar da memória do navegador, atualiza a contagem
            addEventListener('pageshow', atualizar);
        }
    </script>
</body>
</html>
