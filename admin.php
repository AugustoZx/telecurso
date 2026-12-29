<?php
    require_once __DIR__ . '/lib_sessao.php';

    /* -------- Proteção dupla: precisa estar logado E ser admin -------- */
    if (!isset($_SESSION['aluno_id'])) {
        header('Location: index.php');
        exit;
    }
    if (empty($_SESSION['adm']) || (int)$_SESSION['adm'] !== 1) {
        // Não é administrador: manda de volta ao painel comum
        header('Location: dashboard.php');
        exit;
    }

    include_once('config.php');
    include_once('cursos.php');
    include_once('lib_csrf.php');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_validar();

    $CURSOS = buscar_cursos_ativos($conexao);

    /* -------- Limpeza automática de contas inativas (mais de 30 dias) --------
       A hospedagem gratuita não tem agendador (cron), então a verificação roda
       quando o administrador abre este painel. Administradores nunca são
       removidos. A exclusão é permanente e leva junto o progresso, os
       certificados e os resultados de quiz do aluno (libera espaço no banco). */
    $removidos_inativos = 0;
    if ($conexao->query("DELETE FROM alunos WHERE adm = 0 AND ultimo_login < (NOW() - INTERVAL 30 DAY)")) {
        $removidos_inativos = $conexao->affected_rows;
    }

    /* -------- Validação matemática do CPF (dígitos verificadores) -------- */
    function cpf_valido($cpf) {
        $cpf = preg_replace('/\D/', '', $cpf); // mantém só números
        if (strlen($cpf) !== 11) return false;
        // Rejeita sequências repetidas (00000000000, 11111111111, ...)
        if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int)$cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ((int)$cpf[$t] !== $digito) return false;
        }
        return true;
    }

    /* -------- O CPF já pertence a outro aluno? (campo cpf é UNIQUE) --------
       Compara só os números, para valer com ou sem pontuação.
       Na edição, $ignorar_id é o próprio aluno. */
    function cpf_em_uso($conexao, $cpf, $ignorar_id = 0) {
        $numeros = preg_replace('/\D/', '', $cpf);
        $stmt = $conexao->prepare(
            "SELECT id FROM alunos WHERE REPLACE(REPLACE(cpf, '.', ''), '-', '') = ? AND id <> ? LIMIT 1"
        );
        $stmt->bind_param("si", $numeros, $ignorar_id);
        $stmt->execute();
        $stmt->store_result();
        $em_uso = $stmt->num_rows > 0;
        $stmt->close();
        return $em_uso;
    }

    /* -------- Gera uma senha inicial aleatoria e facil de digitar --------
       Sem letras/numeros ambiguos (0 O 1 l i). O aluno troca no 1o acesso. */
    function gerar_senha_inicial() {
        $letras = 'abcdefghjkmnpqrstuvwxyz23456789';
        $senha = '';
        for ($i = 0; $i < 6; $i++) {
            $senha .= $letras[random_int(0, strlen($letras) - 1)];
        }
        return $senha;
    }

    /* -------- Processa o cadastro de um novo aluno (POST) -------- */
    $cadastro_msg  = '';
    $cadastro_erro = false;
    $abrir_modal   = false; // reabre o modal caso haja erro de validação

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'cadastrar') {
        $abrir_modal = true;

        $novo_user = trim($_POST['user'] ?? '');
        $novo_nome = trim($_POST['nome'] ?? '');
        $novo_cpf  = trim($_POST['cpf'] ?? '');
        $novo_nasc = $_POST['data_nasc'] ?? '';
        $novo_adm  = isset($_POST['adm']) ? 1 : 0;

        /* Senha inicial única, gerada agora e guardada com hash. O aluno é
           obrigado a trocá-la no primeiro login (trocar_senha = 1). A versão
           legível é mostrada ao admin uma vez (mais abaixo). */
        $senha_inicial = gerar_senha_inicial();
        $novo_pass = password_hash($senha_inicial, PASSWORD_DEFAULT);

        /* -------- Validação básica -------- */
        if ($novo_user === '' || $novo_nome === '' || $novo_cpf === '' || $novo_nasc === '') {
            $cadastro_erro = true;
            $cadastro_msg  = 'Preencha todos os campos obrigatórios.';
        } elseif (!cpf_valido($novo_cpf)) {
            $cadastro_erro = true;
            $cadastro_msg  = 'CPF inválido. Verifique os números digitados.';
        } else {
            // Verifica se o usuário já existe (campo user é UNIQUE)
            $chk = $conexao->prepare("SELECT id FROM alunos WHERE user = ?");
            $chk->bind_param("s", $novo_user);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                $cadastro_erro = true;
                $cadastro_msg  = 'Esse nome de usuário já está em uso.';
            } elseif (cpf_em_uso($conexao, $novo_cpf)) {
                $cadastro_erro = true;
                $cadastro_msg  = 'Já existe um aluno cadastrado com esse CPF.';
            } else {
                $ins = $conexao->prepare(
                    "INSERT INTO alunos (user, pass, trocar_senha, nome, cpf, data_nasc, adm, aula)
                     VALUES (?, ?, 1, ?, ?, ?, ?, 1)"
                );
                $ins->bind_param("sssssi", $novo_user, $novo_pass, $novo_nome, $novo_cpf, $novo_nasc, $novo_adm);

                if ($ins->execute()) {
                    // Guarda usuário e senha inicial para mostrá-los ao admin na próxima página
                    $_SESSION['senha_inicial'] = $senha_inicial;
                    $_SESSION['user_inicial']  = $novo_user;
                    // Redireciona (padrão PRG) para evitar reenvio do formulário
                    header('Location: admin.php?cadastro=ok');
                    exit;
                } else {
                    $cadastro_erro = true;
                    $cadastro_msg  = 'Erro ao cadastrar aluno. Tente novamente.';
                }
            }
            $chk->close();
        }
    }

    if (isset($_GET['cadastro']) && $_GET['cadastro'] === 'ok') {
        $cadastro_msg = 'Aluno cadastrado com sucesso!';
    }

    /* -------- Processa a EDIÇÃO de um aluno (POST) -------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'editar') {
        $ed_id   = (int)($_POST['id'] ?? 0);
        $ed_user = trim($_POST['user'] ?? '');
        $ed_nome = trim($_POST['nome'] ?? '');
        $ed_cpf  = trim($_POST['cpf'] ?? '');
        $ed_nasc = $_POST['data_nasc'] ?? '';
        $ed_adm  = isset($_POST['adm']) ? 1 : 0;
        $ed_reset_senha = isset($_POST['resetar_senha']) ? 1 : 0;

        if ($ed_id > 0 && $ed_user !== '' && $ed_nome !== '' && $ed_cpf !== '' && $ed_nasc !== '' && cpf_valido($ed_cpf)) {
            // Verifica se o usuário já pertence a OUTRO aluno (user é UNIQUE)
            $chk = $conexao->prepare("SELECT id FROM alunos WHERE user = ? AND id <> ?");
            $chk->bind_param("si", $ed_user, $ed_id);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                header('Location: admin.php?edicao=erro');
                exit;
            }
            $chk->close();

            if (cpf_em_uso($conexao, $ed_cpf, $ed_id)) {
                header('Location: admin.php?edicao=cpf');
                exit;
            }

            if ($ed_reset_senha) {
                // Gera uma nova senha inicial (guardada com hash) e força troca no próximo login
                $senha_inicial = gerar_senha_inicial();
                $senha_hash = password_hash($senha_inicial, PASSWORD_DEFAULT);
                $_SESSION['senha_inicial'] = $senha_inicial;
                $_SESSION['user_inicial']  = $ed_user;
                $upd = $conexao->prepare(
                    "UPDATE alunos SET user = ?, pass = ?, trocar_senha = 1, nome = ?, cpf = ?, data_nasc = ?, adm = ? WHERE id = ?"
                );
                $upd->bind_param("sssssii", $ed_user, $senha_hash, $ed_nome, $ed_cpf, $ed_nasc, $ed_adm, $ed_id);
            } else {
                // Mantém a senha atual
                $upd = $conexao->prepare(
                    "UPDATE alunos SET user = ?, nome = ?, cpf = ?, data_nasc = ?, adm = ? WHERE id = ?"
                );
                $upd->bind_param("ssssii", $ed_user, $ed_nome, $ed_cpf, $ed_nasc, $ed_adm, $ed_id);
            }
            $upd->execute();

            // Se o admin editou o PRÓPRIO cadastro, atualiza a sessão para o
            // nome e o usuário novos aparecerem na hora (saudação e menu lêem
            // da sessão, definida no login).
            if ($ed_id === (int)$_SESSION['aluno_id']) {
                $_SESSION['aluno_nome'] = $ed_nome;
                $_SESSION['aluno_user'] = $ed_user;
            }

            header('Location: admin.php?edicao=ok');
            exit;
        }
        header('Location: admin.php?edicao=erro');
        exit;
    }

    /* -------- Processa a EXCLUSÃO de um aluno (POST) -------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'excluir') {
        $del_id = (int)($_POST['id'] ?? 0);
        // Evita que o admin exclua a própria conta
        if ($del_id > 0 && $del_id !== (int)$_SESSION['aluno_id']) {
            $del = $conexao->prepare("DELETE FROM alunos WHERE id = ?");
            $del->bind_param("i", $del_id);
            $del->execute();
            header('Location: admin.php?exclusao=ok');
            exit;
        }
        header('Location: admin.php?exclusao=erro');
        exit;
    }

    /* -------- Reseta o PROGRESSO de um aluno (POST) --------
       curso   = slug do módulo, ou '*' para todos
       alcance = 'quiz' (só as tentativas do quiz) ou 'tudo' (aulas + quiz)
       Certificados já emitidos não são apagados. */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'resetar_progresso') {
        $rs_id      = (int)($_POST['id'] ?? 0);
        $rs_curso   = (string)($_POST['curso'] ?? '');
        $rs_alcance = (string)($_POST['alcance'] ?? '');

        if ($rs_id <= 0 || ($rs_curso !== '*' && !isset($CURSOS[$rs_curso])) || !in_array($rs_alcance, ['quiz', 'tudo'], true)) {
            header('Location: admin.php?reset=erro');
            exit;
        }

        $tabelas  = $rs_alcance === 'tudo' ? ['quiz_resultados', 'aulas_concluidas'] : ['quiz_resultados'];
        $apagados = 0;
        $conexao->begin_transaction();
        try {
            foreach ($tabelas as $tabela) {
                if ($rs_curso === '*') {
                    $del = $conexao->prepare("DELETE FROM $tabela WHERE aluno_id = ?");
                    $del->bind_param("i", $rs_id);
                } else {
                    $del = $conexao->prepare("DELETE FROM $tabela WHERE aluno_id = ? AND curso_id = ?");
                    $del->bind_param("is", $rs_id, $rs_curso);
                }
                $del->execute();
                $apagados += $del->affected_rows;
            }
            $conexao->commit();
        } catch (Exception $e) {
            $conexao->rollback();
            header('Location: admin.php?reset=erro');
            exit;
        }
        header('Location: admin.php?reset=' . ($apagados > 0 ? 'ok' : 'nada'));
        exit;
    }

    if (isset($_GET['reset'])) {
        $msgs_reset = [
            'ok'   => 'Progresso resetado com sucesso!',
            'nada' => 'Não havia progresso para resetar.',
        ];
        $cadastro_msg  = $msgs_reset[$_GET['reset']] ?? 'Não foi possível resetar o progresso.';
        $cadastro_erro = $_GET['reset'] !== 'ok';
    }
    if (isset($_GET['edicao'])) {
        $cadastro_msg  = $_GET['edicao'] === 'ok' ? 'Aluno atualizado com sucesso!' : 'Não foi possível editar (usuário duplicado ou dados inválidos).';
        if ($_GET['edicao'] === 'cpf') $cadastro_msg = 'Não foi possível editar: já existe outro aluno com esse CPF.';
        $cadastro_erro = $_GET['edicao'] !== 'ok';
    }
    if (isset($_GET['exclusao'])) {
        $cadastro_msg  = $_GET['exclusao'] === 'ok' ? 'Aluno excluído com sucesso!' : 'Não foi possível excluir o aluno.';
        $cadastro_erro = $_GET['exclusao'] !== 'ok';
    }
    if (isset($_GET['cert'])) {
        switch ($_GET['cert']) {
            case 'incompleto':
                $cadastro_msg  = 'O aluno ainda não concluiu a última aula do curso. Certificado indisponível.';
                $cadastro_erro = true;
                break;
            case 'erro':
                $cadastro_msg  = 'Não foi possível gerar o certificado. Verifique se a biblioteca FPDF está instalada.';
                $cadastro_erro = true;
                break;
            default:
                $cadastro_msg  = 'Certificado gerado com sucesso!';
                $cadastro_erro = false;
        }
    }

    /* -------- Dados de acesso recém-gerados: mostra ao admin uma vez -------- */
    $aluno_cred_user  = '';
    $aluno_cred_senha = '';
    if (!$cadastro_erro && !empty($_SESSION['senha_inicial'])
        && ((isset($_GET['cadastro']) && $_GET['cadastro'] === 'ok')
            || (isset($_GET['edicao']) && $_GET['edicao'] === 'ok'))) {
        $aluno_cred_user  = $_SESSION['user_inicial'] ?? '';
        $aluno_cred_senha = $_SESSION['senha_inicial'];
    }
    unset($_SESSION['senha_inicial'], $_SESSION['user_inicial']);

    /* -------- Filtro de busca por nome/usuário (opcional) -------- */
    $busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

    /* -------- Total de aulas de todos os cursos somados -------- */
    $total_aulas_plataforma = 0;
    foreach ($CURSOS as $c) {
        $total_aulas_plataforma += count($c['aulas']);
    }

    /* -------- Busca todos os alunos (com filtro opcional) -------- */
    if ($busca !== '') {
        $sql = "SELECT id, nome, user, cpf, data_nasc, adm, ultimo_login FROM alunos
                WHERE nome LIKE ? OR user LIKE ?
                ORDER BY nome ASC";
        $stmt = $conexao->prepare($sql);
        $curinga = '%' . $busca . '%';
        $stmt->bind_param("ss", $curinga, $curinga);
    } else {
        $sql = "SELECT id, nome, user, cpf, data_nasc, adm, ultimo_login FROM alunos ORDER BY nome ASC";
        $stmt = $conexao->prepare($sql);
    }
    $stmt->execute();
    $alunos = $stmt->get_result();

    /* -------- Progresso de todos os alunos, por curso --------
       Um único SELECT agrupado; guardamos num array em memória. */
    $prog = []; // aluno_id => [ curso_id => concluidas ]
    $res = $conexao->query("SELECT aluno_id, curso_id, COUNT(*) AS concluidas
                            FROM aulas_concluidas
                            GROUP BY aluno_id, curso_id");
    if ($res) {
        while ($l = $res->fetch_assoc()) {
            $prog[$l['aluno_id']][$l['curso_id']] = (int)$l['concluidas'];
        }
    }

    /* -------- Melhor nota de cada aluno no quiz de cada curso (para a janela de resetar) -------- */
    $notas_quiz = []; // aluno_id => [ curso_id => melhor percentual ]
    $res = $conexao->query("SELECT aluno_id, curso_id, MAX(percentual) AS melhor
                            FROM quiz_resultados
                            GROUP BY aluno_id, curso_id");
    while ($l = $res->fetch_assoc()) {
        $notas_quiz[$l['aluno_id']][$l['curso_id']] = (float)$l['melhor'];
    }

    /* -------- Alunos que concluíram o curso marcado como "gera certificado" --------
       Concluir = todas as aulas desse curso + quiz aprovado (quando houver quiz). */
    $concluiu_certificado = []; // aluno_id => true
    $curso_cert_slug = null;
    foreach ($CURSOS as $slug => $c) {
        if ((int) $c['certifica_conclusao'] === 1) { $curso_cert_slug = $slug; break; }
    }
    if ($curso_cert_slug !== null) {
        $total_cert = total_aulas($CURSOS, $curso_cert_slug);
        $tem_quiz_cert = curso_tem_quiz($CURSOS, $curso_cert_slug);
        $nota_min_cert = $CURSOS[$curso_cert_slug]['nota_minima_quiz'];

        $quiz_melhor = []; // aluno_id => melhor percentual no quiz desse curso
        $rq = $conexao->prepare("SELECT aluno_id, MAX(percentual) AS melhor FROM quiz_resultados WHERE curso_id = ? GROUP BY aluno_id");
        $rq->bind_param("s", $curso_cert_slug);
        $rq->execute();
        $resq = $rq->get_result();
        while ($l = $resq->fetch_assoc()) {
            $quiz_melhor[(int) $l['aluno_id']] = (float) $l['melhor'];
        }

        foreach ($prog as $aid => $porCurso) {
            $feitas = $porCurso[$curso_cert_slug] ?? 0;
            if ($total_cert > 0 && $feitas >= $total_cert) {
                $aprovado_quiz = !$tem_quiz_cert || (($quiz_melhor[$aid] ?? 0) >= $nota_min_cert);
                if ($aprovado_quiz) $concluiu_certificado[(int) $aid] = true;
            }
        }
    }

    /* -------- Números gerais para os cartões do topo -------- */
    $total_alunos = $alunos->num_rows;

    // Alunos que já concluíram pelo menos uma aula
    $ativos = 0;
    // Total de aulas concluídas somando todo mundo
    $total_concluidas_geral = 0;
    foreach ($prog as $aluno_id => $cursos_do_aluno) {
        $soma_aluno = array_sum($cursos_do_aluno);
        if ($soma_aluno > 0) $ativos++;
        $total_concluidas_geral += $soma_aluno;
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
    <title>Administração</title>

    <style>
        /* ===================== NÚMEROS ===================== */
        .numeros { display: flex; flex-wrap: wrap; gap: 20px 56px; margin-bottom: 32px; }
        .numeros > div { display: flex; align-items: center; gap: 14px; }
        .numeros .num { color: var(--azul); font-size: 46px; font-weight: 800; letter-spacing: -0.03em; line-height: 1; font-variant-numeric: tabular-nums; }
        .numeros .rot { max-width: 12ch; color: var(--texto-2); font-size: 16px; line-height: 1.25; }

        /* ===================== BUSCA ===================== */
        .barra-busca form { display: flex; align-items: center; gap: 10px; margin-bottom: 20px; }
        .barra-busca .caixa { position: relative; flex: 1; min-width: 0; }
        .barra-busca .caixa svg { position: absolute; top: 50%; left: 18px; width: 22px; height: 22px; color: var(--texto-2); transform: translateY(-50%); pointer-events: none; }
        .barra-busca input { padding-left: 52px; border-radius: 999px; }
        .btn-buscar { min-height: 54px; padding-inline: 28px; background-color: var(--azul); color: #fff; font-size: 18px; }
        .btn-buscar:hover { background-color: var(--vermelho); }

        /* ===================== ALUNOS ===================== */
        .tabela-wrap { border-radius: var(--raio-g); background-color: #fff; }
        .tabela-admin { width: 100%; border-collapse: collapse; }
        .tabela-admin th { padding: 22px 12px 12px; color: var(--texto-2); font-size: 16px; font-weight: 600; line-height: 1.3; text-align: left; vertical-align: bottom; }
        .tabela-admin td { padding: 16px 12px; border-top: 1px solid var(--linha); vertical-align: middle; }
        .tabela-admin th:first-child, .tabela-admin td:first-child { padding-left: 28px; }
        .tabela-admin th:last-child, .tabela-admin td:last-child { padding-right: 24px; }
        .tabela-admin tbody tr { transition: background-color 0.2s; }
        .tabela-admin tbody tr:hover { background-color: var(--azul-suave); }
        .tabela-admin tbody tr:last-child td:first-child { border-bottom-left-radius: var(--raio-g); }
        .tabela-admin tbody tr:last-child td:last-child { border-bottom-right-radius: var(--raio-g); }

        .quem { display: flex; align-items: center; gap: 14px; }
        .nome-aluno { display: block; color: var(--azul); font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
        .user-aluno { color: var(--texto-2); font-size: 16px; overflow-wrap: anywhere; }
        .quem .etiqueta { margin-left: 4px; font-size: 14px; padding: 1px 10px; }
        .cel-curso .barra { width: 96px; margin-bottom: 6px; }
        .mini-texto { color: var(--texto-2); font-size: 16px; font-variant-numeric: tabular-nums; }
        .cel-total .anel { width: 62px; --cor: var(--azul); }
        .cel-total .anel.cheio { --cor: var(--verde); }
        .cel-total .anel::before { inset: 7px; }
        .cel-total .anel strong { color: var(--azul); font-size: 16px; letter-spacing: 0; }

        .total-acoes { display: flex; justify-content: flex-end; gap: 8px; }
        .menu-acoes { position: relative; }
        .menu-acoes summary { list-style: none; }
        .menu-acoes summary::-webkit-details-marker { display: none; }
        .menu-acoes[open] summary { background-color: var(--azul); color: #fff; }

        .menu-caixa {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            z-index: 20;
            display: grid;
            gap: 4px;
            width: 230px;
            padding: 8px;
            border-radius: var(--raio-m);
            background-color: #fff;
            box-shadow: var(--sombra);
            transform-origin: top right;
            animation: abrir-menu 0.25s var(--suave) both;
        }

        .menu-caixa .btn-acao { width: 100%; justify-content: flex-start; border-radius: 12px; background-color: transparent; }
        .menu-caixa .btn-acao:not(:disabled):hover { background-color: var(--azul-claro); color: var(--azul); }
        .menu-caixa .btn-excluir:not(:disabled):hover { background-color: #fdeaea; color: #9b2226; }
        @keyframes abrir-menu { from { opacity: 0; transform: scale(0.92) translateY(-6px); } }

        .vazio { padding: 48px 24px; text-align: center; }
        .aviso-senha-padrao { margin-bottom: 20px; padding: 14px 18px; border-radius: var(--raio-p); background-color: var(--azul-suave); font-size: 17px; line-height: 1.45; }

        .dados-aluno { margin-bottom: 20px; padding: 16px 18px; border-radius: var(--raio-p); background-color: var(--azul-suave); font-size: 17px; line-height: 1.5; }
        .dados-aluno-titulo { margin: 0 0 12px; }
        .dados-aluno-linhas { display: flex; flex-wrap: wrap; gap: 6px 32px; margin-bottom: 14px; }
        .dados-aluno-linhas span { color: #555; }
        .dados-aluno-linhas strong { font-size: 21px; letter-spacing: 0.5px; }
        .btn-copiar-dados { cursor: pointer; border: none; border-radius: var(--raio-p); padding: 11px 20px; font-size: 16px; font-weight: 700; background-color: var(--azul); color: #fff; transition: background-color 0.2s; }
        .btn-copiar-dados:hover { background-color: var(--vermelho); }
        .btn-copiar-dados.copiado { background-color: var(--verde); }

        .ult-acesso { display: block; color: var(--texto-2); font-size: 14px; margin-top: 3px; }
        .ult-acesso.alerta { color: #b4690e; font-weight: 600; }
        .aviso-inativos { margin-bottom: 20px; padding: 13px 18px; border-radius: var(--raio-p); background-color: #fff6e9; border: 1px solid #f0d9b5; color: #8a5a12; font-size: 16px; line-height: 1.45; }

        /* Em telas menores cada aluno vira um cartão, sem rolagem lateral */
        @media (max-width: 1180px) {
            .tabela-wrap { background: none; }
            .tabela-admin, .tabela-admin tbody { display: block; }
            .tabela-admin thead { display: none; }

            .tabela-admin tbody tr {
                position: relative;
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: 14px;
                margin-bottom: 16px;
                padding: 24px;
                border-radius: var(--raio-g);
                background-color: #fff;
            }

            .tabela-admin tbody tr:has([open]) { z-index: 5; }
            .tabela-admin tbody tr:hover { background-color: #fff; }
            .tabela-admin td, .tabela-admin td:first-child, .tabela-admin td:last-child { display: block; padding: 0; border: none; }
            .tabela-admin .cel-aluno { padding-right: 84px; }
            .tabela-admin .cel-total { position: absolute; top: 24px; right: 24px; }

            .tabela-admin .cel-curso { display: grid; grid-template-columns: minmax(0, 1fr) minmax(70px, 34%) 40px; gap: 14px; align-items: center; }
            .cel-curso::before { content: attr(data-rotulo); font-size: 17px; line-height: 1.3; }
            .cel-curso .barra { width: 100%; margin: 0; }
            .mini-texto { text-align: right; }
            .total-acoes { justify-content: flex-start; margin-top: 6px; }
            .menu-caixa { right: auto; left: 0; transform-origin: top left; }
        }

        @media (max-width: 900px) {
            .numeros { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
            .numeros .num { font-size: 36px; }
        }

        @media (max-width: 480px) {
            .numeros > div { gap: 10px; }
            .cabecalho .btn-cadastrar { width: 100%; }
            .barra-busca form { flex-wrap: wrap; }
            .barra-busca .caixa { flex-basis: 100%; }
            .barra-busca .btn-buscar { flex: 1; }
            .menu-caixa { left: -60px; }
        }
    </style>
</head>
<body class="app no-select">

    <?php $pagina = 'alunos'; include 'menu.php'; ?>

    <main class="pagina">
        <header class="cabecalho entra">
            <div>
                <h1>Alunos</h1>
                <p>Acompanhe o progresso dos alunos em cada curso.</p>
            </div>
            <button type="button" class="btn-cadastrar" onclick="abrirModalCadastro()">Cadastrar aluno</button>
        </header>

        <!-- Resumo -->
        <section class="numeros entra" style="--i: 1" aria-label="Resumo geral">
            <div>
                <span class="num" data-contar><?= (int)$total_alunos ?></span>
                <span class="rot">Alunos <?= $busca !== '' ? 'encontrados' : 'cadastrados' ?></span>
            </div>
            <div>
                <span class="num" data-contar><?= (int)$ativos ?></span>
                <span class="rot">Alunos com progresso</span>
            </div>
            <div>
                <span class="num" data-contar><?= (int)$total_concluidas_geral ?></span>
                <span class="rot">Aulas concluídas no total</span>
            </div>
            <div>
                <span class="num" data-contar><?= count($CURSOS) ?></span>
                <span class="rot">Módulos disponíveis</span>
            </div>
        </section>

        <!-- Resultado da última ação (erros do cadastro aparecem dentro da janela de cadastro) -->
        <?php if ($removidos_inativos > 0): ?>
            <p class="aviso-inativos" role="status">
                <?= $removidos_inativos ?> <?= $removidos_inativos === 1 ? 'conta inativa' : 'contas inativas' ?> há mais de 30 dias <?= $removidos_inativos === 1 ? 'foi removida' : 'foram removidas' ?> automaticamente para liberar espaço no banco.
            </p>
        <?php endif; ?>

        <?php if ($cadastro_msg !== '' && !$abrir_modal): ?>
            <p class="msg-feedback <?= $cadastro_erro ? 'erro' : 'ok' ?>" role="status"><?= htmlspecialchars($cadastro_msg) ?></p>
        <?php endif; ?>

        <!-- Dados de acesso do aluno recém-gerados (mostrados uma única vez) -->
        <?php if ($aluno_cred_user !== '' || $aluno_cred_senha !== ''): ?>
            <div class="dados-aluno" role="status">
                <p class="dados-aluno-titulo">Aqui estão os dados de acesso do aluno. Anote ou copie e entregue a ele &mdash; no primeiro acesso ele vai criar a própria senha.</p>
                <div class="dados-aluno-linhas">
                    <div><span>Usuário:</span> <strong><?= htmlspecialchars($aluno_cred_user) ?></strong></div>
                    <div><span>Senha:</span> <strong><?= htmlspecialchars($aluno_cred_senha) ?></strong></div>
                </div>
                <button type="button" class="btn-copiar-dados"
                    data-copia="<?= htmlspecialchars('Usuário: ' . $aluno_cred_user . '   Senha: ' . $aluno_cred_senha, ENT_QUOTES) ?>"
                    onclick="copiarDadosAluno(this)">Copiar usuário e senha</button>
            </div>
            <script>
            function copiarDadosAluno(btn) {
                var txt = btn.getAttribute('data-copia') || '';
                if (!btn.getAttribute('data-label')) { btn.setAttribute('data-label', btn.textContent); }
                function feito() {
                    btn.textContent = 'Copiado!';
                    btn.classList.add('copiado');
                    setTimeout(function () { btn.textContent = btn.getAttribute('data-label'); btn.classList.remove('copiado'); }, 2000);
                }
                function manual() {
                    var ta = document.createElement('textarea');
                    ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild(ta); ta.focus(); ta.select();
                    try { document.execCommand('copy'); feito(); } catch (e) { window.prompt('Copie os dados abaixo:', txt); }
                    document.body.removeChild(ta);
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(txt).then(feito, manual);
                } else { manual(); }
            }
            </script>
        <?php endif; ?>

        <!-- Busca -->
        <section class="barra-busca" aria-label="Buscar aluno">
            <form method="get" action="admin.php">
                <div class="caixa">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
                <input type="text" name="busca" placeholder="Buscar por nome ou usuário" aria-label="Buscar por nome ou usuário"
                       value="<?= htmlspecialchars($busca) ?>">
                </div>
                <button type="submit" class="btn-buscar">Buscar</button>
                <?php if ($busca !== ''): ?>
                    <a class="btn-acao btn-limpar" href="admin.php">Limpar</a>
                <?php endif; ?>
            </form>
        </section>

        <!-- Tabela de alunos x cursos -->
        <section class="tabela-wrap entra" style="--i: 2" aria-label="Progresso dos alunos">
            <?php if ($total_alunos === 0): ?>
                <p class="vazio">Nenhum aluno encontrado.</p>
            <?php else: ?>
            <table class="tabela-admin">
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <?php foreach ($CURSOS as $curso): ?>
                            <th><?= htmlspecialchars($curso['nome']) ?></th>
                        <?php endforeach; ?>
                        <th>Total</th>
                        <th><span class="so-leitor">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($aluno = $alunos->fetch_assoc()):
                        $aid = $aluno['id'];
                        $soma_aluno = 0;
                    ?>
                        <tr>
                            <td class="cel-aluno">
                                <div class="quem">
                                <span class="avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($aluno['nome']), 0, 1))) ?></span>
                                <div>
                                <span class="nome-aluno"><?= htmlspecialchars($aluno['nome']) ?></span>
                                <span class="user-aluno">@<?= htmlspecialchars($aluno['user']) ?></span>
                                <?php if ((int)$aluno['adm'] === 1): ?>
                                    <span class="etiqueta">Admin</span>
                                <?php endif; ?>
                                <?php
                                    $dias_inativo = (int) floor((time() - strtotime($aluno['ultimo_login'])) / 86400);
                                    $perto_remocao = $dias_inativo >= 25 && (int)$aluno['adm'] !== 1;
                                ?>
                                <span class="ult-acesso <?= $perto_remocao ? 'alerta' : '' ?>">
                                    Último acesso: <?= date('d/m/Y', strtotime($aluno['ultimo_login'])) ?>
                                    (<?= $dias_inativo === 0 ? 'hoje' : 'há ' . $dias_inativo . ($dias_inativo === 1 ? ' dia' : ' dias') ?>)
                                </span>
                                </div>
                                </div>
                            </td>

                            <?php foreach ($CURSOS as $curso_id => $curso):
                                $total_c    = count($curso['aulas']);
                                $feitas     = isset($prog[$aid][$curso_id]) ? $prog[$aid][$curso_id] : 0;
                                $soma_aluno += $feitas;
                                $pct        = $total_c > 0 ? round(($feitas / $total_c) * 100) : 0;
                                $completo   = $feitas >= $total_c && $total_c > 0;
                            ?>
                                <td class="cel-curso" data-rotulo="<?= htmlspecialchars($curso['nome'], ENT_QUOTES) ?>">
                                    <div class="barra" role="progressbar"
                                         aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"
                                         aria-label="<?= $feitas ?> de <?= $total_c ?> aulas" title="<?= $feitas ?> de <?= $total_c ?> aulas">
                                        <div class="barra-preenchida <?= $completo ? 'ok' : '' ?>"
                                             style="width: <?= $pct ?>%"></div>
                                    </div>
                                    <span class="mini-texto"><?= $feitas ?>/<?= $total_c ?></span>
                                </td>
                            <?php endforeach; ?>

                            <?php
                                $pct_total = $total_aulas_plataforma > 0
                                    ? round(($soma_aluno / $total_aulas_plataforma) * 100) : 0;
                            ?>
                            <td class="cel-total" data-rotulo="Total"><div class="anel <?= $pct_total >= 100 ? 'cheio' : '' ?>" style="--valor: <?= $pct_total ?>"><strong><?= $pct_total ?>%</strong></div></td>
                            <td>
                                <div class="total-acoes">
                                    <button type="button" class="btn-acao btn-editar"
                                        title="Editar aluno"
                                        data-id="<?= (int)$aluno['id'] ?>"
                                        data-nome="<?= htmlspecialchars($aluno['nome'], ENT_QUOTES) ?>"
                                        data-user="<?= htmlspecialchars($aluno['user'], ENT_QUOTES) ?>"
                                        data-cpf="<?= htmlspecialchars($aluno['cpf'], ENT_QUOTES) ?>"
                                        data-nasc="<?= htmlspecialchars($aluno['data_nasc'], ENT_QUOTES) ?>"
                                        data-adm="<?= (int)$aluno['adm'] ?>"
                                        onclick="abrirModalEditar(this)">Editar</button>

                                    <details class="menu-acoes">
                                    <summary class="btn-acao">Mais<span class="so-leitor"> ações para <?= htmlspecialchars($aluno['nome']) ?></span></summary>
                                    <div class="menu-caixa">
                                    <?php
                                        // Módulos em que o aluno já fez alguma coisa
                                        $com_progresso = [];
                                        foreach ($CURSOS as $slug => $c) {
                                            $feitas_c = $prog[$aid][$slug] ?? 0;
                                            $nota_c   = $notas_quiz[$aid][$slug] ?? null;
                                            if ($feitas_c > 0 || $nota_c !== null) {
                                                $com_progresso[] = [
                                                    'curso' => $slug, 'nome' => $c['nome'], 'feitas' => $feitas_c,
                                                    'total' => count($c['aulas']), 'nota' => $nota_c,
                                                ];
                                            }
                                        }
                                    ?>
                                    <button type="button" class="btn-acao btn-resetar"
                                        title="<?= $com_progresso ? 'Resetar o progresso do aluno' : 'O aluno ainda não tem progresso' ?>"
                                        data-id="<?= (int)$aluno['id'] ?>"
                                        data-nome="<?= htmlspecialchars($aluno['nome'], ENT_QUOTES) ?>"
                                        data-progresso="<?= htmlspecialchars(json_encode($com_progresso), ENT_QUOTES) ?>"
                                        onclick="abrirModalResetar(this)" <?= $com_progresso ? '' : 'disabled' ?>>Resetar progresso</button>

                                    <?php if (isset($concluiu_certificado[(int)$aluno['id']])): ?>
                                        <a class="btn-acao btn-certificado"
                                           href="certificado.php?aluno_id=<?= (int)$aluno['id'] ?>"
                                           target="_blank" rel="noopener"
                                           title="Gerar certificado de conclusão">Certificado</a>
                                    <?php else: ?>
                                        <button type="button" class="btn-acao btn-certificado-off"
                                                title="O aluno ainda não concluiu a última aula do curso"
                                                disabled>Certificado</button>
                                    <?php endif; ?>

                                    <form method="post" action="admin.php" class="form-excluir"
                                        onsubmit="return confirmarExclusao('<?= htmlspecialchars(addslashes($aluno['nome']), ENT_QUOTES) ?>');">
                                        <?php csrf_campo(); ?>
                                        <input type="hidden" name="acao" value="excluir">
                                        <input type="hidden" name="id" value="<?= (int)$aluno['id'] ?>">
                                        <button type="submit" class="btn-acao btn-excluir" title="Excluir aluno">Excluir aluno</button>
                                    </form>
                                    </div>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </section>
    </main>

    <!-- Popup / Modal de cadastro de aluno -->
    <div class="modal-overlay <?= $abrir_modal ? 'aberto' : '' ?>" id="modalCadastro">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="tituloModal">
            <div class="modal-topo">
                <h2 id="tituloModal">Cadastrar novo aluno</h2>
                <button type="button" class="btn-fechar-modal" onclick="fecharModalCadastro()">Cancelar</button>
            </div>
            <p class="modal-sub">Preencha os dados do aluno abaixo.</p>

            <?php if ($abrir_modal && $cadastro_erro && $cadastro_msg !== ''): ?>
                <p class="msg-feedback erro" role="alert"><?= htmlspecialchars($cadastro_msg) ?></p>
            <?php endif; ?>

            <form method="post" action="admin.php"><?php csrf_campo(); ?>
                <input type="hidden" name="acao" value="cadastrar">

                <div class="campo">
                    <label for="c_nome">Nome completo</label>
                    <input type="text" id="c_nome" name="nome" maxlength="164"
                           value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>" required>
                </div>

                <div class="campo">
                    <label for="c_user">Usuário</label>
                    <input type="text" id="c_user" name="user" maxlength="25"
                           value="<?= htmlspecialchars($_POST['user'] ?? '') ?>" required>
                </div>

                <div class="aviso-senha-padrao">
                    A senha inicial será <strong>gerada automaticamente</strong> ao concluir o
                    cadastro e aparecerá aqui para você anotar. O aluno vai criar a própria senha
                    no primeiro acesso.
                </div>

                <div class="campo">
                    <label for="c_cpf">CPF</label>
                    <input type="text" id="c_cpf" name="cpf" maxlength="15"
                           placeholder="000.000.000-00"
                           value="<?= htmlspecialchars($_POST['cpf'] ?? '') ?>" required>
                </div>

                <div class="campo">
                    <label for="c_nasc">Data de nascimento</label>
                    <input type="date" id="c_nasc" name="data_nasc"
                           value="<?= htmlspecialchars($_POST['data_nasc'] ?? '') ?>" required>
                </div>

                <div class="campo-check">
                    <input type="checkbox" id="c_adm" name="adm" value="1"
                           <?= isset($_POST['adm']) ? 'checked' : '' ?>>
                    <label for="c_adm">Tornar administrador</label>
                </div>

                <div class="modal-acoes">
                    <button type="submit" class="btn-salvar">Salvar aluno</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Popup / Modal de EDIÇÃO de aluno -->
    <div class="modal-overlay" id="modalEditar">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="tituloModalEditar">
            <div class="modal-topo">
                <h2 id="tituloModalEditar">Editar aluno</h2>
                <button type="button" class="btn-fechar-modal" onclick="fecharModalEditar()">Cancelar</button>
            </div>
            <p class="modal-sub">Altere os dados do aluno abaixo.</p>

            <form method="post" action="admin.php"><?php csrf_campo(); ?>
                <input type="hidden" name="acao" value="editar">
                <input type="hidden" name="id" id="e_id">

                <div class="campo">
                    <label for="e_nome">Nome completo</label>
                    <input type="text" id="e_nome" name="nome" maxlength="164" required>
                </div>

                <div class="campo">
                    <label for="e_user">Usuário</label>
                    <input type="text" id="e_user" name="user" maxlength="25" required>
                </div>

                <div class="campo-check">
                    <input type="checkbox" id="e_resetar_senha" name="resetar_senha" value="1">
                    <label for="e_resetar_senha">Gerar uma nova senha para o aluno (mostrada após salvar). Ele terá que trocá-la no próximo login.</label>
                </div>

                <div class="campo">
                    <label for="e_cpf">CPF</label>
                    <input type="text" id="e_cpf" name="cpf" maxlength="15"
                           placeholder="000.000.000-00" required>
                </div>

                <div class="campo">
                    <label for="e_nasc">Data de nascimento</label>
                    <input type="date" id="e_nasc" name="data_nasc" required>
                </div>

                <div class="campo-check">
                    <input type="checkbox" id="e_adm" name="adm" value="1">
                    <label for="e_adm">Tornar administrador</label>
                </div>

                <div class="modal-acoes">
                    <button type="submit" class="btn-salvar">Salvar alterações</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Janela de RESETAR PROGRESSO -->
    <div class="modal-overlay" id="modalResetar">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="tituloModalResetar">
            <div class="modal-topo">
                <h2 id="tituloModalResetar">Resetar progresso</h2>
                <button type="button" class="btn-fechar-modal" onclick="fecharModalResetar()">Cancelar</button>
            </div>
            <p class="modal-sub">Aluno: <strong id="r_nome"></strong></p>

            <form method="post" action="admin.php" id="formResetar"><?php csrf_campo(); ?>
                <input type="hidden" name="acao" value="resetar_progresso">
                <input type="hidden" name="id" id="r_id">

                <div class="campo">
                    <label for="r_curso">Módulo</label>
                    <select name="curso" id="r_curso" required></select>
                </div>

                <span class="rotulo">O que o aluno vai refazer</span>
                <div class="campo-check">
                    <input type="radio" id="r_quiz" name="alcance" value="quiz" required>
                    <label for="r_quiz">Só o quiz. As aulas continuam concluídas.</label>
                </div>
                <div class="campo-check">
                    <input type="radio" id="r_tudo" name="alcance" value="tudo">
                    <label for="r_tudo">As aulas e o quiz, desde o começo.</label>
                </div>

                <div class="aviso-senha-padrao">
                    Os módulos seguintes ficam bloqueados até o aluno concluir este de novo.
                    Essa ação não pode ser desfeita.
                </div>

                <div class="modal-acoes">
                    <button type="submit" class="btn-salvar">Resetar progresso</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        // ===== Abrir e fechar janelas (o Tab não sai da janela aberta) =====
        const foraDaJanela = Array.from(document.querySelectorAll('.topo-logo, .menu, main > *'))
            .filter(function (el) { return !el.classList.contains('modal-overlay'); });
        let quemAbriu = null;

        function mostrarJanela(janela) {
            quemAbriu = document.activeElement;
            janela.classList.add('aberto');
            janela.scrollTop = 0;
            document.body.style.overflow = 'hidden';
            foraDaJanela.forEach(function (el) { el.inert = true; });
            janela.querySelector('.campo input, .campo textarea, .campo select').focus();
        }

        function esconderJanela(janela) {
            if (!janela.classList.contains('aberto')) return;
            janela.classList.remove('aberto');
            document.body.style.overflow = '';
            foraDaJanela.forEach(function (el) { el.inert = false; });
            if (quemAbriu) quemAbriu.focus();
        }

        // Fecha ao clicar fora da caixa ou com a tecla ESC
        document.querySelectorAll('.modal-overlay').forEach(function (janela) {
            janela.addEventListener('mousedown', function (e) {
                if (e.target === janela) esconderJanela(janela);
            });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-overlay.aberto').forEach(esconderJanela);
            }
        });

        /* -------- Modal de cadastro -------- */
        const modalCadastro = document.getElementById('modalCadastro');

        function abrirModalCadastro() {
            mostrarJanela(modalCadastro);
        }
        function fecharModalCadastro() {
            esconderJanela(modalCadastro);
        }

        // Se o cadastro voltou com erro, a janela já vem aberta
        if (modalCadastro.classList.contains('aberto')) abrirModalCadastro();

        /* -------- Modal de edição -------- */
        const modalEditar = document.getElementById('modalEditar');

        function abrirModalEditar(btn) {
            document.getElementById('e_id').value   = btn.dataset.id;
            document.getElementById('e_nome').value = btn.dataset.nome;
            document.getElementById('e_user').value = btn.dataset.user;
            document.getElementById('e_cpf').value  = btn.dataset.cpf;
            document.getElementById('e_nasc').value = btn.dataset.nasc;
            document.getElementById('e_resetar_senha').checked = false;
            document.getElementById('e_adm').checked = btn.dataset.adm === '1';
            mostrarJanela(modalEditar);
        }
        function fecharModalEditar() {
            esconderJanela(modalEditar);
        }

        /* -------- Modal de resetar progresso -------- */
        const modalResetar = document.getElementById('modalResetar');
        const resetCurso = document.getElementById('r_curso');
        const resetQuiz = document.getElementById('r_quiz');
        const resetTudo = document.getElementById('r_tudo');
        let progressoAluno = [];

        function abrirModalResetar(btn) {
            progressoAluno = JSON.parse(btn.dataset.progresso);
            document.getElementById('r_id').value = btn.dataset.id;
            document.getElementById('r_nome').textContent = btn.dataset.nome;

            resetCurso.innerHTML = '';
            progressoAluno.forEach(function (p) {
                let texto = p.nome + ' (' + p.feitas + ' de ' + p.total + ' aulas';
                if (p.nota !== null) texto += ', quiz ' + Math.round(p.nota) + '%';
                resetCurso.add(new Option(texto + ')', p.curso));
            });
            resetCurso.add(new Option('Todos os módulos', '*'));

            ajustarAlcance();
            mostrarJanela(modalResetar);
        }
        function fecharModalResetar() {
            esconderJanela(modalResetar);
        }

        // "Só o quiz" só faz sentido se o aluno já respondeu o quiz do módulo escolhido
        function ajustarAlcance() {
            const temQuiz = progressoAluno.some(function (p) {
                return p.nota !== null && (resetCurso.value === '*' || p.curso === resetCurso.value);
            });
            resetQuiz.disabled = !temQuiz;
            resetQuiz.checked = temQuiz;
            resetTudo.checked = !temQuiz;
        }
        resetCurso.addEventListener('change', ajustarAlcance);

        document.getElementById('formResetar').addEventListener('submit', function (e) {
            const modulo = resetCurso.value === '*' ? 'todos os módulos'
                : '"' + progressoAluno.find(function (p) { return p.curso === resetCurso.value; }).nome + '"';
            const oque = resetQuiz.checked ? 'o quiz' : 'as aulas e o quiz';
            const nome = document.getElementById('r_nome').textContent;
            if (!confirm('Resetar ' + oque + ' de ' + modulo + ' para "' + nome + '"?\nEssa ação não pode ser desfeita.')) {
                e.preventDefault();
            }
        });

        /* -------- Confirmação de exclusão -------- */
        function confirmarExclusao(nome) {
            return confirm('Tem certeza que deseja excluir o aluno "' + nome + '"?\nEssa ação não pode ser desfeita.');
        }

        /* -------- Máscara automática do CPF (000.000.000-00) -------- */
        function mascararCPF(valor) {
            valor = valor.replace(/\D/g, '').slice(0, 11); // só números, máx. 11
            valor = valor.replace(/(\d{3})(\d)/, '$1.$2');
            valor = valor.replace(/(\d{3})(\d)/, '$1.$2');
            valor = valor.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            return valor;
        }

        /* -------- Validação matemática do CPF (dígitos verificadores) -------- */
        function cpfValido(cpf) {
            cpf = cpf.replace(/\D/g, '');
            if (cpf.length !== 11) return false;
            // Rejeita sequências repetidas (000..., 111..., etc.)
            if (/^(\d)\1{10}$/.test(cpf)) return false;

            let soma = 0;
            for (let i = 0; i < 9; i++) {
                soma += parseInt(cpf.charAt(i)) * (10 - i);
            }
            let resto = (soma * 10) % 11;
            if (resto === 10 || resto === 11) resto = 0;
            if (resto !== parseInt(cpf.charAt(9))) return false;

            soma = 0;
            for (let i = 0; i < 10; i++) {
                soma += parseInt(cpf.charAt(i)) * (11 - i);
            }
            resto = (soma * 10) % 11;
            if (resto === 10 || resto === 11) resto = 0;
            if (resto !== parseInt(cpf.charAt(10))) return false;

            return true;
        }

        // Aplica a máscara enquanto o usuário digita, nos dois modais
        ['c_cpf', 'e_cpf'].forEach(function (id) {
            const campo = document.getElementById(id);
            if (!campo) return;
            campo.addEventListener('input', function () {
                this.value = mascararCPF(this.value);
            });
            // Valida ao enviar o formulário
            campo.closest('form').addEventListener('submit', function (e) {
                if (!cpfValido(campo.value)) {
                    e.preventDefault();
                    campo.focus();
                    alert('CPF inválido. Verifique os números digitados.');
                }
            });
        });
    </script>

</body>
</html>
