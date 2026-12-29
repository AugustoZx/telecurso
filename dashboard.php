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

    $aluno_id   = $_SESSION['aluno_id'];
    $aluno_nome = $_SESSION['aluno_nome'] ?? $_SESSION['aluno_user'] ?? 'Aluno';

    /* -------- Troca de senha obrigatória --------
       Definida no login (vLogin.php) a partir da coluna `trocar_senha`. */
    $precisa_trocar_senha = !empty($_SESSION['trocar_senha']);

    $senha_trocada_ok = isset($_GET['senha']) && $_GET['senha'] === 'ok';

    $senha_erro_msg = '';
    if (isset($_GET['senha_erro'])) {
        switch ($_GET['senha_erro']) {
            case 'confirmacao':
                $senha_erro_msg = 'As senhas digitadas não coincidem.';
                break;
            case 'tamanho':
                $senha_erro_msg = 'A nova senha deve ter pelo menos 6 caracteres.';
                break;
            case 'padrao':
                $senha_erro_msg = 'Escolha uma senha diferente da senha padrão (123).';
                break;
            default:
                $senha_erro_msg = 'Não foi possível trocar a senha. Tente novamente.';
        }
    }

    /* -------- Frases motivacionais --------
       Adicione novas frases aqui, uma por linha, entre aspas simples e vírgula. */
    $FRASES_MOTIVACIONAIS = [
        'Continue seus estudos de onde parou.',
        'Cada aula concluída é um passo mais perto do seu objetivo.',
        'O conhecimento é a única riqueza que ninguém pode tirar de você.',
        'Grandes conquistas começam com a decisão de tentar.',
        'Aprender hoje é construir o seu amanhã.',
        'A persistência é o caminho do êxito.',
        'Você é capaz de mais do que imagina. Siga em frente!',
        'Pequenos progressos diários levam a grandes resultados.',
    ];

    /* Escolhe uma frase aleatória a cada carregamento da página */
    $frase_do_dia = $FRASES_MOTIVACIONAIS[array_rand($FRASES_MOTIVACIONAIS)];

    /* -------- Busca o progresso do aluno no banco --------
       Usa a mesma função de curso.php/quiz.php (cursos.php), que traz também
       a melhor nota do quiz — necessária para o desbloqueio do próximo módulo. */
    $progresso = buscar_progresso($conexao, $aluno_id);

    /* -------- Quais aulas o aluno já concluiu, em cada módulo --------
       Formato: curso_id => [aula_num => true] */
    $feitas = [];
    $stmt = $conexao->prepare("SELECT curso_id, aula_num FROM aulas_concluidas WHERE aluno_id = ?");
    $stmt->bind_param("i", $aluno_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($l = $res->fetch_assoc()) {
        $feitas[$l['curso_id']][(int) $l['aula_num']] = true;
    }

    /* -------- Módulo atual --------
       Como os módulos são liberados em sequência, o atual é sempre o
       primeiro que ainda não foi concluído. Fica null quando terminou tudo. */
    $modulo_atual       = null;
    $modulos_concluidos = 0;
    foreach ($CURSOS as $curso_id => $curso) {
        if (curso_concluido($CURSOS, $curso_id, $progresso)) {
            $modulos_concluidos++;
        } elseif ($modulo_atual === null) {
            $modulo_atual = $curso_id;
        }
    }
    $terminou_tudo = !empty($CURSOS) && $modulo_atual === null;

    /* Algum dos módulos dá direito a certificado? (emitido pela equipe em admin.php) */
    $tem_certificado = in_array(1, array_column($CURSOS, 'certifica_conclusao'), true);

    /* Ícones usados na trilha */
    $ICONE_OK      = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.5 12.5l4.2 4.2L18.5 8"/></svg>';
    $ICONE_CADEADO = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="11" width="12" height="9" rx="2"/><path d="M9 11V8.5a3 3 0 0 1 6 0V11"/></svg>';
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
    <title>Meu Painel</title>
    <style>
        /* ===================== DESTAQUE: módulo atual + total do curso ===================== */
        .destaque { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 20px; }

        .atual {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 210px;
            gap: 40px;
            align-items: center;
            padding: 44px;
            border-radius: var(--raio-g);
            background-color: var(--azul);
            color: #dbe4f8;
        }

        .atual h2 { color: #fff; font-size: clamp(30px, 3.4vw, 44px); font-weight: 800; }
        .atual .desc { margin-top: 10px; }
        .atual .partes { margin: 28px 0 10px; }
        .atual .proxima { margin: 24px 0 20px; color: #fff; font-size: 20px; line-height: 1.4; }
        .atual-img { padding: 26px; border-radius: var(--raio-g); background-color: #fff; }
        .atual-img img { display: block; width: 100%; aspect-ratio: 1; object-fit: contain; transition: transform 0.6s var(--suave); }
        .atual:hover .atual-img img { transform: scale(1.06) rotate(-2deg); }

        .geral {
            display: grid;
            align-content: center;
            justify-items: center;
            gap: 22px;
            padding: 32px 24px;
            border-radius: var(--raio-g);
            background-color: #fff;
            text-align: center;
            line-height: 1.4;
        }

        .geral strong { color: var(--azul); }

        /* ===================== CAMINHO DAS AULAS ===================== */
        .bloco { margin-top: 56px; }
        .bloco > h2 { margin-bottom: 24px; font-size: 30px; font-weight: 800; }

        .caminho {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 32px 0;
            list-style: none;
        }

        .caminho li { position: relative; }

        /* Linha até a próxima aula */
        .caminho li:not(:last-child)::before {
            content: "";
            position: absolute;
            top: 27px;
            left: 56px;
            right: 0;
            height: 4px;
            background-color: #cbd3e4;
            transform-origin: left;
            animation: crescer 0.5s calc(var(--i) * 70ms + 200ms) var(--suave) both;
        }

        .caminho li.feita:not(:last-child)::before { background-color: var(--verde); }

        .caminho a, .caminho .travada { display: block; padding-right: 22px; border-radius: 14px; color: var(--texto); font-weight: 600; line-height: 1.35; text-decoration: none; }
        .caminho .travada { color: var(--texto-2); font-weight: 400; }

        .bola {
            position: relative;
            width: 58px;
            height: 58px;
            display: grid;
            place-items: center;
            margin-bottom: 12px;
            border-radius: 50%;
            background-color: #fff;
            color: var(--azul);
            font-size: 20px;
            font-weight: 700;
            transition: transform 0.35s var(--suave);
        }

        .bola svg { width: 26px; height: 26px; }
        .feita .bola { background-color: var(--verde); color: #fff; }
        .feita .bola svg { stroke-width: 2.8; }
        .agora .bola { background-color: var(--vermelho); color: #fff; }
        .agora .bola::after { content: ""; position: absolute; inset: 0; border-radius: 50%; border: 3px solid var(--vermelho); animation: pulsar 2s ease-out 4; opacity: 0; }
        .travada .bola { background-color: #dfe3ec; color: var(--texto-2); }
        .caminho a:hover { color: var(--azul); text-decoration: underline; text-underline-offset: 4px; }
        .caminho a:hover .bola { transform: scale(1.1); }

        @keyframes pulsar { from { opacity: 0.8; transform: scale(1); } to { opacity: 0; transform: scale(1.5); } }

        /* ===================== OUTROS MÓDULOS ===================== */
        .modulos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: 20px; list-style: none; }

        .modulo {
            display: flex;
            align-items: center;
            gap: 22px;
            padding: 24px;
            border-radius: var(--raio-g);
            background-color: #fff;
        }

        .modulo > img { flex: none; width: 92px; height: 92px; padding: 12px; border-radius: 20px; background-color: var(--azul-suave); object-fit: contain; }
        .modulo h3 { font-size: 23px; }
        .modulo p { margin: 4px 0 0; font-size: 17px; line-height: 1.4; }
        .modulo .btn-acao { margin-top: 12px; }
        .estado { color: #1c5c38; font-weight: 700; }
        .estado svg { width: 20px; height: 20px; margin-right: 2px; vertical-align: -4px; stroke-width: 2.8; }
        .bloqueado { background-color: #e4e7ee; }
        .bloqueado > img { background-color: #eef0f5; filter: grayscale(1); opacity: 0.6; }
        .bloqueado h3, .bloqueado .estado { color: var(--texto-2); }

        .boasvindas-texto p { margin-bottom: 14px; }
        #boasVindasOverlay .btn, #senhaOverlay .btn { width: 100%; margin-top: 8px; }

        @media (max-width: 1150px) {
            .destaque { grid-template-columns: minmax(0, 1fr); }
            .geral { grid-template-columns: auto 1fr; justify-items: start; text-align: left; padding: 24px 32px; }
            .geral .anel { width: 116px; }
            .geral .anel::before { inset: 11px; }
            .geral .anel strong { font-size: 28px; }
        }

        @media (max-width: 640px) {
            .atual { grid-template-columns: minmax(0, 1fr); gap: 20px; padding: 28px 24px; }
            .atual-img { order: -1; justify-self: start; width: 104px; padding: 14px; border-radius: 20px; }
            .atual .btn { width: 100%; }
            .bloco { margin-top: 44px; }

            /* No celular o caminho desce em vez de seguir para o lado */
            .caminho { grid-template-columns: minmax(0, 1fr); gap: 18px; }
            .caminho a, .caminho .travada { display: flex; align-items: center; gap: 16px; padding-right: 0; }
            .bola { flex: none; margin: 0; }
            .caminho li:not(:last-child)::before { top: 58px; left: 27px; right: auto; width: 4px; height: 18px; transform-origin: top; animation: none; }
            .modulo { padding: 20px; gap: 16px; }
            .modulo > img { width: 76px; height: 76px; }
        }
    </style>
</head>
<body class="app no-select" data-bloqueios>

    <?php $pagina = 'painel'; include 'menu.php'; ?>

    <?php
        /* Só para exibição: números do módulo atual e do curso inteiro */
        $aulas_total = $aulas_feitas_total = 0;
        foreach ($CURSOS as $id => $c) {
            $t = total_aulas($CURSOS, $id);
            $aulas_total += $t;
            $aulas_feitas_total += aulas_concluidas_todas($CURSOS, $id, $progresso) ? $t : min($t, count($feitas[$id] ?? []));
        }
        $percentual_total = $aulas_total > 0 ? round($aulas_feitas_total / $aulas_total * 100) : 0;
        $SETA = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

        if ($modulo_atual !== null) {
            $curso        = $CURSOS[$modulo_atual];
            $total        = total_aulas($CURSOS, $modulo_atual);
            $tem_quiz     = curso_tem_quiz($CURSOS, $modulo_atual);
            $nota_quiz    = melhor_nota_quiz($modulo_atual, $progresso);
            $url_curso    = 'curso.php?curso=' . urlencode($modulo_atual) . '&amp;aula=';
            $url_quiz     = 'quiz.php?curso=' . urlencode($modulo_atual);
            $aulas_feitas = $feitas[$modulo_atual] ?? [];
            $aulas_ok     = aulas_concluidas_todas($CURSOS, $modulo_atual, $progresso);

            // Próxima aula = a primeira que ainda não foi concluída
            $proxima    = null;
            $concluidas = 0;
            for ($n = 1; $n <= $total; $n++) {
                if (isset($aulas_feitas[$n])) $concluidas++;
                elseif ($proxima === null)    $proxima = $n;
            }
            if ($aulas_ok) { $proxima = null; $concluidas = $total; }
        }
    ?>

    <main class="pagina">
        <header class="cabecalho entra">
            <div>
                <h1>Olá, <?= htmlspecialchars($aluno_nome) ?>!</h1>
                <p><?= htmlspecialchars($frase_do_dia) ?></p>
            </div>
        </header>

        <!-- Aviso de módulo bloqueado (vem de curso.php/quiz.php) -->
        <?php if (isset($_GET['bloqueado']) && is_string($_GET['bloqueado']) && isset($CURSOS[$_GET['bloqueado']])):
            $nome_bloqueado  = $CURSOS[$_GET['bloqueado']]['nome'];
            $nome_requisito  = curso_anterior_nome($CURSOS, $_GET['bloqueado']);
        ?>
            <div class="aviso atencao" role="alert">
                O módulo <strong><?= htmlspecialchars($nome_bloqueado) ?></strong> ainda está bloqueado.
                <?php if ($nome_requisito): ?>
                    Conclua <strong><?= htmlspecialchars($nome_requisito) ?></strong> para liberá-lo.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($CURSOS)): ?>
            <p class="aviso atencao">Nenhum módulo disponível no momento.</p>
        <?php else: ?>

        <div class="destaque">
            <?php if ($terminou_tudo): ?>
                <!-- Todos os módulos concluídos -->
                <section class="atual no-azul entra" style="--i: 1; grid-template-columns: minmax(0, 1fr)">
                    <div>
                        <h2>Parabéns, você concluiu todos os módulos!</h2>
                        <?php if ($tem_certificado): ?>
                            <p class="proxima">Procure a equipe do Telecentro para pedir o seu certificado.</p>
                        <?php endif; ?>
                        <p>As aulas continuam aqui para você revisar quando quiser.</p>
                    </div>
                </section>
            <?php else: ?>
                <!-- Módulo atual -->
                <section class="atual no-azul entra" style="--i: 1" aria-labelledby="tituloAtual">
                    <div>
                        <h2 id="tituloAtual"><?= htmlspecialchars($curso['nome']) ?></h2>
                        <p class="desc"><?= htmlspecialchars($curso['descricao']) ?></p>

                        <?php if ($total === 0): ?>
                            <p class="proxima"><strong>As aulas deste módulo ainda não foram publicadas.</strong></p>
                        <?php else: ?>
                            <div class="partes" aria-hidden="true">
                                <?php for ($n = 1; $n <= $total; $n++): ?>
                                    <i style="--i: <?= $n ?>" class="<?= $aulas_ok || isset($aulas_feitas[$n]) ? 'feita' : '' ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <p><?= $concluidas ?> de <?= $total ?> <?= $total === 1 ? 'aula concluída' : 'aulas concluídas' ?></p>

                            <?php if ($aulas_ok): ?>
                                <p class="proxima">
                                    <?php if ($nota_quiz > 0): ?>
                                        Sua melhor nota no quiz foi <?= round($nota_quiz) ?>%. Você precisa de <?= $curso['nota_minima_quiz'] ?>% para concluir o módulo.
                                    <?php else: ?>
                                        Falta só o quiz. Acerte pelo menos <?= $curso['nota_minima_quiz'] ?>% para concluir o módulo.
                                    <?php endif; ?>
                                </p>
                                <a class="btn" href="<?= $url_quiz ?>"><?= $nota_quiz > 0 ? 'Refazer o quiz' : 'Fazer o quiz' ?> <?= $SETA ?></a>
                            <?php else: ?>
                                <p class="proxima">Próxima aula: <strong><?= htmlspecialchars($curso['aulas'][$proxima - 1]['titulo']) ?></strong></p>
                                <a class="btn" href="<?= $url_curso . $proxima ?>">
                                    <?= $concluidas > 0 ? 'Continuar na aula ' . $proxima : 'Começar módulo' ?> <?= $SETA ?>
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="atual-img"><img src="<?= htmlspecialchars($curso['imagem']) ?>" alt=""></div>
                </section>
            <?php endif; ?>

            <!-- Total do curso -->
            <section class="geral entra" style="--i: 2" aria-label="Seu progresso no curso inteiro">
                <div class="anel" style="--valor: <?= $percentual_total ?>; --cor: <?= $percentual_total == 100 ? 'var(--verde)' : 'var(--vermelho)' ?>">
                    <strong data-contar><?= $percentual_total ?>%</strong>
                </div>
                <p>
                    <strong><?= $aulas_feitas_total ?> de <?= $aulas_total ?></strong> aulas do curso<br>
                    <strong><?= $modulos_concluidos ?> de <?= count($CURSOS) ?></strong> módulos concluídos
                </p>
            </section>
        </div>

        <?php if ($modulo_atual !== null && $total > 0): ?>
            <!-- Caminho das aulas do módulo atual -->
            <section class="bloco" aria-labelledby="tituloAulas">
                <h2 id="tituloAulas">Aulas do módulo</h2>
                <ol class="caminho">
                    <?php foreach ($curso['aulas'] as $i => $aula):
                        $n     = $i + 1;
                        $feita = $aulas_ok || isset($aulas_feitas[$n]);
                    ?>
                        <li class="entra <?= $feita ? 'feita' : ($n === $proxima ? 'agora' : '') ?>" style="--i: <?= $i ?>">
                            <a href="<?= $url_curso . $n ?>">
                                <span class="bola" aria-hidden="true"><?= $feita ? $ICONE_OK : $n ?></span>
                                <span><?= htmlspecialchars($aula['titulo']) ?><?php if ($feita): ?><span class="so-leitor"> (concluída)</span><?php endif; ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($tem_quiz): ?>
                        <li class="entra <?= $aulas_ok ? 'agora' : '' ?>" style="--i: <?= $total ?>">
                            <?php if ($aulas_ok): ?>
                                <a href="<?= $url_quiz ?>"><span class="bola" aria-hidden="true">?</span><span>Quiz do módulo</span></a>
                            <?php else: ?>
                                <span class="travada"><span class="bola"><?= $ICONE_CADEADO ?></span><span>Quiz, liberado ao terminar as aulas</span></span>
                            <?php endif; ?>
                        </li>
                    <?php endif; ?>
                </ol>
            </section>
        <?php endif; ?>

        <?php if (count($CURSOS) > 1 || $terminou_tudo): ?>
            <section class="bloco" aria-labelledby="tituloModulos">
                <h2 id="tituloModulos"><?= $terminou_tudo ? 'Módulos' : 'Outros módulos' ?></h2>
                <ul class="modulos">
                    <?php foreach ($CURSOS as $curso_id => $c):
                        if ($curso_id === $modulo_atual) continue;
                        $terminou = curso_concluido($CURSOS, $curso_id, $progresso); // aulas + quiz aprovado
                    ?>
                        <li class="modulo <?= $terminou ? '' : 'bloqueado' ?>">
                            <img src="<?= htmlspecialchars($c['imagem']) ?>" alt="">
                            <div>
                                <h3><?= htmlspecialchars($c['nome']) ?></h3>
                                <?php if ($terminou): ?>
                                    <p>
                                        <span class="estado"><?= $ICONE_OK ?> Concluído</span><?php if (curso_tem_quiz($CURSOS, $curso_id)): ?>, com <?= round(melhor_nota_quiz($curso_id, $progresso)) ?>% de acertos no quiz<?php endif; ?>
                                    </p>
                                    <a class="btn-acao" href="curso.php?curso=<?= urlencode($curso_id) ?>&amp;aula=1">Revisar<span class="so-leitor"> <?= htmlspecialchars($c['nome']) ?></span></a>
                                <?php else: ?>
                                    <p><span class="estado"><?= $ICONE_CADEADO ?> Bloqueado.</span> Conclua <strong><?= htmlspecialchars(curso_anterior_nome($CURSOS, $curso_id)) ?></strong> para liberar.</p>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- ===== JANELA OBRIGATÓRIA: TROCAR SENHA (primeiro acesso) ===== -->
    <div class="modal-overlay <?= $precisa_trocar_senha ? 'aberto' : '' ?>" id="senhaOverlay">
        <div class="modal-box" style="max-width: 500px" role="dialog" aria-modal="true" aria-labelledby="tituloSenha">
            <h2 id="tituloSenha">Crie a sua senha</h2>
            <p class="modal-sub" style="margin-top: 8px">Este é o seu primeiro acesso. Antes de começar, troque a senha padrão por uma só sua.</p>

            <div class="erro-msg <?= $senha_erro_msg !== '' ? 'visivel' : '' ?>" role="alert"><?= htmlspecialchars($senha_erro_msg) ?></div>

            <form action="trocar_senha.php" method="POST"><?php csrf_campo(); ?>
                <div class="campo">
                    <label for="nova_senha">Nova senha</label>
                    <input type="password" id="nova_senha" name="nova_senha" autocomplete="new-password"
                           placeholder="Digite a nova senha" minlength="6" required>
                    <p class="campo-dica">Use pelo menos 6 letras ou números.</p>
                </div>
                <div class="campo">
                    <label for="confirmar_senha">Confirmar nova senha</label>
                    <input type="password" id="confirmar_senha" name="confirmar_senha" autocomplete="new-password"
                           placeholder="Repita a nova senha" minlength="6" required>
                </div>
                <button type="submit" class="btn">Salvar nova senha</button>
            </form>
        </div>
    </div>

    <!-- ===== JANELA: BOAS-VINDAS (depois de trocar a senha pela 1ª vez) ===== -->
    <div class="modal-overlay <?= $senha_trocada_ok ? 'aberto' : '' ?>" id="boasVindasOverlay">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="tituloBoasVindas">
            <p class="aviso sucesso">Senha alterada com sucesso.</p>
            <h2 id="tituloBoasVindas" style="margin-bottom: 18px">Bem-vindo ao Curso de Informática Básica</h2>

            <div class="boasvindas-texto">
                <p>Neste curso, você aprenderá a utilizar o computador de forma simples, prática e segura.</p>
                <p>Durante as aulas, conheceremos os principais recursos do Windows, aprenderemos a utilizar o teclado e o mouse e realizaremos atividades nos programas Microsoft Word e Microsoft Excel.</p>
                <p>As aulas serão apresentadas com explicações passo a passo, imagens e exercícios práticos. Não é necessário ter experiência anterior com computadores.</p>
                <p>Ao final do curso, você estará preparado para criar e organizar pastas, utilizar recursos básicos da internet, elaborar documentos no Word e criar planilhas simples no Excel.</p>
            </div>

            <button type="button" class="btn" id="comecarBoasVindas">Vamos começar!</button>
        </div>
    </div>

    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        const foraDaJanela = document.querySelectorAll('.topo-logo, .menu, main');
        function travarFundo(travar) {
            document.body.style.overflow = travar ? 'hidden' : '';
            foraDaJanela.forEach(function (el) { el.inert = travar; });
        }

        // ===== Troca de senha obrigatória =====
        // Sem botão de fechar, sem clique fora e sem ESC: o aluno precisa trocar a senha.
        if (document.getElementById('senhaOverlay').classList.contains('aberto')) {
            travarFundo(true);
            document.getElementById('nova_senha').focus();
        }

        // ===== Boas-vindas: fecha no botão, clicando fora ou com ESC =====
        const boasVindasOverlay = document.getElementById('boasVindasOverlay');
        function fecharBoasVindas() {
            boasVindasOverlay.classList.remove('aberto');
            travarFundo(false);
        }
        if (boasVindasOverlay.classList.contains('aberto')) {
            travarFundo(true);
            document.getElementById('comecarBoasVindas').focus();
        }
        document.getElementById('comecarBoasVindas').addEventListener('click', fecharBoasVindas);
        boasVindasOverlay.addEventListener('click', function (e) {
            if (e.target === boasVindasOverlay) fecharBoasVindas();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && boasVindasOverlay.classList.contains('aberto')) fecharBoasVindas();
        });
    </script>
</body>
</html>
