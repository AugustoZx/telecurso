<?php
    require_once __DIR__ . '/lib_sessao.php';

    /* -------- Proteção dupla: precisa estar logado E ser administrador -------- */
    if (!isset($_SESSION['aluno_id'])) {
        header('Location: index.php');
        exit;
    }
    if (empty($_SESSION['adm']) || (int)$_SESSION['adm'] !== 1) {
        header('Location: dashboard.php');
        exit;
    }

    include_once('config.php');
    include_once('cursos.php');
    include_once('lib_upload.php');
    include_once('lib_html.php');
    include_once('lib_csrf.php');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_validar();

    /* -------- Helpers -------- */

    function flash($tipo, $texto) {
        $_SESSION['flash'] = ['tipo' => $tipo, 'texto' => $texto];
    }

    function gerar_slug($conexao, $nome) {
        $base = strtolower($nome);
        $convertido = @iconv('UTF-8', 'ASCII//TRANSLIT', $base);
        if ($convertido !== false) $base = $convertido;
        $base = preg_replace('/[^a-z0-9]+/', '-', $base);
        $base = trim($base, '-');
        if ($base === '') $base = 'curso';

        $slug = $base;
        $i = 2;
        while (true) {
            $chk = $conexao->prepare("SELECT id FROM cursos WHERE slug = ?");
            $chk->bind_param("s", $slug);
            $chk->execute();
            $chk->store_result();
            $existe = $chk->num_rows > 0;
            $chk->close();
            if (!$existe) break;
            $slug = $base . '-' . $i;
            $i++;
        }
        return $slug;
    }

    // Existe algum registro de conclusão de aula para este curso (slug)?
    function curso_tem_progresso($conexao, $slug) {
        $stmt = $conexao->prepare("SELECT COUNT(*) AS n FROM aulas_concluidas WHERE curso_id = ?");
        $stmt->bind_param("s", $slug);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        return (int) $r['n'] > 0;
    }

    function listar_imagens_disponiveis() {
        $padroes = ['*.png', '*.jpg', '*.jpeg', '*.webp', '*.gif'];
        $arquivos = [];
        foreach ($padroes as $p) {
            foreach (glob(__DIR__ . '/img/' . $p) as $caminho) {
                $arquivos[] = 'img/' . basename($caminho);
            }
        }
        sort($arquivos);
        return $arquivos;
    }

    $curso_id_sel = isset($_GET['curso_id']) ? (int) $_GET['curso_id'] : 0;

    /* ============================================================
       AÇÕES (POST) — padrão PRG (redireciona depois de processar)
       ============================================================ */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
        $acao = $_POST['acao'];

        /* -------- CURSOS -------- */

        if ($acao === 'criar_curso') {
            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $nota_minima = max(0, min(100, (int) ($_POST['nota_minima_quiz'] ?? 70)));
            $certifica = isset($_POST['certifica_conclusao']) ? 1 : 0;

            if ($nome === '' || $descricao === '') {
                flash('erro', 'Preencha nome e descrição do curso.');
                header('Location: admin_cursos.php');
                exit;
            }

            try {
                $imagem = null;
                if (!empty($_FILES['imagem_upload']['name'])) {
                    $imagem = upload_imagem_curso($_FILES['imagem_upload']);
                }
                if ($imagem === null) {
                    $imagem = trim($_POST['imagem_existente'] ?? '');
                }
                if ($imagem === '' || $imagem === null) {
                    flash('erro', 'Escolha uma imagem existente ou envie uma nova.');
                    header('Location: admin_cursos.php');
                    exit;
                }

                $slug = gerar_slug($conexao, $nome);
                $res = $conexao->query("SELECT COALESCE(MAX(ordem), 0) + 1 AS prox FROM cursos");
                $ordem = (int) $res->fetch_assoc()['prox'];

                $ins = $conexao->prepare(
                    "INSERT INTO cursos (slug, nome, descricao, imagem, ordem, nota_minima_quiz, certifica_conclusao)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $ins->bind_param("ssssiii", $slug, $nome, $descricao, $imagem, $ordem, $nota_minima, $certifica);
                $ins->execute();

                flash('ok', 'Curso criado com sucesso!');
            } catch (RuntimeException $e) {
                flash('erro', $e->getMessage());
            }
            header('Location: admin_cursos.php');
            exit;
        }

        if ($acao === 'editar_curso') {
            $id = (int) ($_POST['id'] ?? 0);
            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $nota_minima = max(0, min(100, (int) ($_POST['nota_minima_quiz'] ?? 70)));
            $certifica = isset($_POST['certifica_conclusao']) ? 1 : 0;

            if ($id <= 0 || $nome === '' || $descricao === '') {
                flash('erro', 'Preencha nome e descrição do curso.');
                header('Location: admin_cursos.php');
                exit;
            }

            try {
                $imagem = null;
                if (!empty($_FILES['imagem_upload']['name'])) {
                    $imagem = upload_imagem_curso($_FILES['imagem_upload']);
                }
                if ($imagem === null) {
                    $imagem = trim($_POST['imagem_existente'] ?? '');
                }
                if ($imagem === '') {
                    flash('erro', 'Escolha uma imagem existente ou envie uma nova.');
                    header('Location: admin_cursos.php');
                    exit;
                }

                $upd = $conexao->prepare(
                    "UPDATE cursos SET nome=?, descricao=?, imagem=?, nota_minima_quiz=?, certifica_conclusao=? WHERE id=?"
                );
                $upd->bind_param("sssiii", $nome, $descricao, $imagem, $nota_minima, $certifica, $id);
                $upd->execute();

                flash('ok', 'Curso atualizado com sucesso!');
            } catch (RuntimeException $e) {
                flash('erro', $e->getMessage());
            }
            header('Location: admin_cursos.php');
            exit;
        }

        if ($acao === 'excluir_curso') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $conexao->prepare("SELECT slug FROM cursos WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $curso = $stmt->get_result()->fetch_assoc();

            if (!$curso) {
                flash('erro', 'Curso não encontrado.');
            } elseif (curso_tem_progresso($conexao, $curso['slug'])) {
                flash('erro', 'Não é possível excluir: alunos já têm progresso registrado neste curso. Desative-o em vez de excluir.');
            } else {
                // Apaga arquivos de mídia das aulas deste curso antes de excluir
                $res = $conexao->prepare("SELECT midia_arquivo FROM aulas WHERE curso_id = ? AND midia_arquivo IS NOT NULL");
                $res->bind_param("i", $id);
                $res->execute();
                $arquivos = $res->get_result();
                while ($a = $arquivos->fetch_assoc()) {
                    remover_midia_aula($a['midia_arquivo']);
                }

                $del = $conexao->prepare("DELETE FROM cursos WHERE id = ?");
                $del->bind_param("i", $id);
                $del->execute();
                flash('ok', 'Módulo excluído com sucesso!');
            }
            header('Location: admin_cursos.php');
            exit;
        }

        if ($acao === 'toggle_ativo_curso') {
            $id = (int) ($_POST['id'] ?? 0);
            $conexao->query("UPDATE cursos SET ativo = 1 - ativo WHERE id = " . $id);
            flash('ok', 'Status do curso atualizado.');
            header('Location: admin_cursos.php');
            exit;
        }

        if ($acao === 'mover_curso') {
            $id = (int) ($_POST['id'] ?? 0);
            $direcao = $_POST['direcao'] ?? '';

            $res = $conexao->query("SELECT id, ordem FROM cursos ORDER BY ordem ASC, id ASC");
            $lista = [];
            while ($l = $res->fetch_assoc()) $lista[] = $l;

            $idx = null;
            foreach ($lista as $i => $l) {
                if ((int) $l['id'] === $id) { $idx = $i; break; }
            }

            if ($idx !== null) {
                $vizinho = null;
                if ($direcao === 'cima' && $idx > 0) $vizinho = $lista[$idx - 1];
                if ($direcao === 'baixo' && $idx < count($lista) - 1) $vizinho = $lista[$idx + 1];

                if ($vizinho !== null) {
                    $stmt = $conexao->prepare("UPDATE cursos SET ordem = ? WHERE id = ?");
                    $stmt->bind_param("ii", $vizinho['ordem'], $id);
                    $stmt->execute();
                    $stmt->bind_param("ii", $lista[$idx]['ordem'], $vizinho['id']);
                    $stmt->execute();
                }
            }
            header('Location: admin_cursos.php');
            exit;
        }

        /* -------- AULAS -------- */

        if ($acao === 'criar_aula') {
            $curso_id = (int) ($_POST['curso_id'] ?? 0);
            $titulo = trim($_POST['titulo'] ?? '');
            $conteudo = sanitizar_html_aula($_POST['conteudo'] ?? '');

            if ($curso_id <= 0 || $titulo === '' || trim(strip_tags($conteudo)) === '') {
                flash('erro', 'Preencha o título e o conteúdo da aula.');
                header('Location: admin_cursos.php?curso_id=' . $curso_id);
                exit;
            }

            try {
                $midia_tipo = 'nenhuma';
                $midia_arquivo = null;
                if (!empty($_FILES['midia']['name'])) {
                    $m = upload_midia_aula($_FILES['midia']);
                    if ($m !== null) {
                        $midia_tipo = $m['midia_tipo'];
                        $midia_arquivo = $m['midia_arquivo'];
                    }
                }

                $res = $conexao->prepare("SELECT COALESCE(MAX(ordem), 0) + 1 AS prox FROM aulas WHERE curso_id = ?");
                $res->bind_param("i", $curso_id);
                $res->execute();
                $ordem = (int) $res->get_result()->fetch_assoc()['prox'];

                $ins = $conexao->prepare(
                    "INSERT INTO aulas (curso_id, ordem, titulo, conteudo, midia_tipo, midia_arquivo)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $ins->bind_param("iissss", $curso_id, $ordem, $titulo, $conteudo, $midia_tipo, $midia_arquivo);
                $ins->execute();

                flash('ok', 'Aula criada com sucesso!');
            } catch (RuntimeException $e) {
                flash('erro', $e->getMessage());
            }
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }

        if ($acao === 'editar_aula') {
            $id = (int) ($_POST['id'] ?? 0);
            $curso_id = (int) ($_POST['curso_id'] ?? 0);
            $titulo = trim($_POST['titulo'] ?? '');
            $conteudo = sanitizar_html_aula($_POST['conteudo'] ?? '');
            $remover_midia = isset($_POST['remover_midia']);

            if ($id <= 0 || $titulo === '' || trim(strip_tags($conteudo)) === '') {
                flash('erro', 'Preencha o título e o conteúdo da aula.');
                header('Location: admin_cursos.php?curso_id=' . $curso_id);
                exit;
            }

            try {
                $stmt = $conexao->prepare("SELECT midia_tipo, midia_arquivo FROM aulas WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $atual = $stmt->get_result()->fetch_assoc();

                $midia_tipo = $atual['midia_tipo'];
                $midia_arquivo = $atual['midia_arquivo'];

                if (!empty($_FILES['midia']['name'])) {
                    $m = upload_midia_aula($_FILES['midia']);
                    if ($m !== null) {
                        remover_midia_aula($midia_arquivo);
                        $midia_tipo = $m['midia_tipo'];
                        $midia_arquivo = $m['midia_arquivo'];
                    }
                } elseif ($remover_midia) {
                    remover_midia_aula($midia_arquivo);
                    $midia_tipo = 'nenhuma';
                    $midia_arquivo = null;
                }

                $upd = $conexao->prepare(
                    "UPDATE aulas SET titulo=?, conteudo=?, midia_tipo=?, midia_arquivo=? WHERE id=?"
                );
                $upd->bind_param("ssssi", $titulo, $conteudo, $midia_tipo, $midia_arquivo, $id);
                $upd->execute();

                flash('ok', 'Aula atualizada com sucesso!');
            } catch (RuntimeException $e) {
                flash('erro', $e->getMessage());
            }
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }

        if ($acao === 'excluir_aula') {
            $id = (int) ($_POST['id'] ?? 0);
            $curso_id = (int) ($_POST['curso_id'] ?? 0);

            $stmt = $conexao->prepare("SELECT slug FROM cursos WHERE id = ?");
            $stmt->bind_param("i", $curso_id);
            $stmt->execute();
            $curso = $stmt->get_result()->fetch_assoc();

            if ($curso && curso_tem_progresso($conexao, $curso['slug'])) {
                flash('erro', 'Não é possível excluir: alunos já concluíram aulas deste curso.');
            } else {
                $stmt = $conexao->prepare("SELECT midia_arquivo FROM aulas WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $aula = $stmt->get_result()->fetch_assoc();
                if ($aula) remover_midia_aula($aula['midia_arquivo']);

                $del = $conexao->prepare("DELETE FROM aulas WHERE id = ?");
                $del->bind_param("i", $id);
                $del->execute();

                // Renumera a ordem das aulas restantes (1..N), já que é seguro (sem progresso)
                $res = $conexao->prepare("SELECT id FROM aulas WHERE curso_id = ? ORDER BY ordem ASC");
                $res->bind_param("i", $curso_id);
                $res->execute();
                $restantes = $res->get_result();
                $nova_ordem = 1;
                $upd = $conexao->prepare("UPDATE aulas SET ordem = ? WHERE id = ?");
                while ($r = $restantes->fetch_assoc()) {
                    $upd->bind_param("ii", $nova_ordem, $r['id']);
                    $upd->execute();
                    $nova_ordem++;
                }

                flash('ok', 'Aula excluída com sucesso!');
            }
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }

        if ($acao === 'mover_aula') {
            $id = (int) ($_POST['id'] ?? 0);
            $curso_id = (int) ($_POST['curso_id'] ?? 0);
            $direcao = $_POST['direcao'] ?? '';

            $stmt = $conexao->prepare("SELECT slug FROM cursos WHERE id = ?");
            $stmt->bind_param("i", $curso_id);
            $stmt->execute();
            $curso = $stmt->get_result()->fetch_assoc();

            if ($curso && curso_tem_progresso($conexao, $curso['slug'])) {
                flash('erro', 'Não é possível reordenar: alunos já concluíram aulas deste curso.');
                header('Location: admin_cursos.php?curso_id=' . $curso_id);
                exit;
            }

            $res = $conexao->prepare("SELECT id, ordem FROM aulas WHERE curso_id = ? ORDER BY ordem ASC, id ASC");
            $res->bind_param("i", $curso_id);
            $res->execute();
            $lista = [];
            $r = $res->get_result();
            while ($l = $r->fetch_assoc()) $lista[] = $l;

            $idx = null;
            foreach ($lista as $i => $l) {
                if ((int) $l['id'] === $id) { $idx = $i; break; }
            }

            if ($idx !== null) {
                $vizinho = null;
                if ($direcao === 'cima' && $idx > 0) $vizinho = $lista[$idx - 1];
                if ($direcao === 'baixo' && $idx < count($lista) - 1) $vizinho = $lista[$idx + 1];

                if ($vizinho !== null) {
                    /* O banco não aceita duas aulas do mesmo curso com a mesma ordem.
                       Por isso a aula sai para uma posição provisória, a vizinha ocupa
                       o lugar dela e só então a aula vai para o lugar da vizinha. */
                    $provisoria = -$id;
                    $conexao->begin_transaction();
                    try {
                        $stmt = $conexao->prepare("UPDATE aulas SET ordem = ? WHERE id = ?");
                        $stmt->bind_param("ii", $provisoria, $id);
                        $stmt->execute();
                        $stmt->bind_param("ii", $lista[$idx]['ordem'], $vizinho['id']);
                        $stmt->execute();
                        $stmt->bind_param("ii", $vizinho['ordem'], $id);
                        $stmt->execute();
                        $conexao->commit();
                    } catch (Exception $e) {
                        $conexao->rollback();
                        flash('erro', 'Não foi possível mudar a ordem das aulas.');
                    }
                }
            }
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }

        /* -------- QUIZ -------- */

        if ($acao === 'criar_pergunta' || $acao === 'editar_pergunta') {
            $curso_id = (int) ($_POST['curso_id'] ?? 0);
            $pergunta_id = (int) ($_POST['id'] ?? 0);
            $enunciado = trim($_POST['enunciado'] ?? '');
            $opcoes = array_map('trim', $_POST['opcoes'] ?? []);
            $correta_idx = isset($_POST['correta']) ? (int) $_POST['correta'] : -1;

            $erro = null;
            if ($enunciado === '') {
                $erro = 'Escreva o enunciado da pergunta.';
            } elseif (count($opcoes) < 2) {
                $erro = 'Cadastre pelo menos 2 opções.';
            } elseif (in_array('', $opcoes, true)) {
                $erro = 'Preencha o texto de todas as opções (ou remova as vazias).';
            } elseif ($correta_idx < 0 || $correta_idx >= count($opcoes)) {
                $erro = 'Selecione qual opção é a correta.';
            }

            if ($erro !== null) {
                flash('erro', $erro);
                header('Location: admin_cursos.php?curso_id=' . $curso_id);
                exit;
            }

            $conexao->begin_transaction();
            try {
                if ($acao === 'criar_pergunta') {
                    $res = $conexao->prepare("SELECT COALESCE(MAX(ordem), 0) + 1 AS prox FROM quiz_perguntas WHERE curso_id = ?");
                    $res->bind_param("i", $curso_id);
                    $res->execute();
                    $ordem = (int) $res->get_result()->fetch_assoc()['prox'];

                    $ins = $conexao->prepare("INSERT INTO quiz_perguntas (curso_id, enunciado, ordem) VALUES (?, ?, ?)");
                    $ins->bind_param("isi", $curso_id, $enunciado, $ordem);
                    $ins->execute();
                    $pergunta_id = $conexao->insert_id;
                } else {
                    $upd = $conexao->prepare("UPDATE quiz_perguntas SET enunciado = ? WHERE id = ?");
                    $upd->bind_param("si", $enunciado, $pergunta_id);
                    $upd->execute();

                    $del = $conexao->prepare("DELETE FROM quiz_opcoes WHERE pergunta_id = ?");
                    $del->bind_param("i", $pergunta_id);
                    $del->execute();
                }

                $ins_op = $conexao->prepare("INSERT INTO quiz_opcoes (pergunta_id, texto, correta, ordem) VALUES (?, ?, ?, ?)");
                foreach ($opcoes as $i => $texto) {
                    $correta = ($i === $correta_idx) ? 1 : 0;
                    $ordem_op = $i + 1;
                    $ins_op->bind_param("isii", $pergunta_id, $texto, $correta, $ordem_op);
                    $ins_op->execute();
                }

                $conexao->commit();
                flash('ok', $acao === 'criar_pergunta' ? 'Pergunta criada com sucesso!' : 'Pergunta atualizada com sucesso!');
            } catch (Exception $e) {
                $conexao->rollback();
                flash('erro', 'Não foi possível salvar a pergunta.');
            }
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }

        if ($acao === 'excluir_pergunta') {
            $id = (int) ($_POST['id'] ?? 0);
            $curso_id = (int) ($_POST['curso_id'] ?? 0);
            $del = $conexao->prepare("DELETE FROM quiz_perguntas WHERE id = ?");
            $del->bind_param("i", $id);
            $del->execute();
            flash('ok', 'Pergunta excluída com sucesso!');
            header('Location: admin_cursos.php?curso_id=' . $curso_id);
            exit;
        }
    }

    /* ============================================================
       LEITURA (GET)
       ============================================================ */
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    $imagens_disponiveis = listar_imagens_disponiveis();

    if ($curso_id_sel > 0) {
        // ---- Modo: gestão de conteúdo de UM curso ----
        $stmt = $conexao->prepare("SELECT * FROM cursos WHERE id = ?");
        $stmt->bind_param("i", $curso_id_sel);
        $stmt->execute();
        $curso_atual = $stmt->get_result()->fetch_assoc();

        if (!$curso_atual) {
            header('Location: admin_cursos.php');
            exit;
        }

        $tem_progresso = curso_tem_progresso($conexao, $curso_atual['slug']);

        $stmt = $conexao->prepare("SELECT * FROM aulas WHERE curso_id = ? ORDER BY ordem ASC");
        $stmt->bind_param("i", $curso_id_sel);
        $stmt->execute();
        $aulas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $stmt = $conexao->prepare("SELECT * FROM quiz_perguntas WHERE curso_id = ? ORDER BY ordem ASC");
        $stmt->bind_param("i", $curso_id_sel);
        $stmt->execute();
        $perguntas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        foreach ($perguntas as &$p) {
            $stmt = $conexao->prepare("SELECT * FROM quiz_opcoes WHERE pergunta_id = ? ORDER BY ordem ASC");
            $stmt->bind_param("i", $p['id']);
            $stmt->execute();
            $p['opcoes'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        unset($p);
    } else {
        // ---- Modo: lista de cursos ----
        $res = $conexao->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM aulas a WHERE a.curso_id = c.id) AS total_aulas,
                    (SELECT COUNT(*) FROM quiz_perguntas q WHERE q.curso_id = c.id) AS total_perguntas
             FROM cursos c ORDER BY c.ordem ASC, c.id ASC"
        );
        $cursos_lista = $res->fetch_all(MYSQLI_ASSOC);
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
    <link rel="stylesheet" href="libs/quill/quill.snow.css">
    <link rel="shortcut icon" type="imagex/png" href="https://salesianossp.org.br/ositaquera/wp-content/uploads/2024/03/wp-favicon-pvi-os-150x150.webp">
    <title>Gerenciar Conteúdo</title>
    <style>
        .vazio { padding: 48px 24px; border-radius: var(--raio-g); background-color: #fff; text-align: center; }
        .lista { list-style: none; display: grid; gap: 12px; }
        .etiquetas { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .ordem { flex: none; display: flex; gap: 6px; }
        .btn-mover { width: 44px; padding: 0; }
        .grupo-botoes { display: flex; flex-wrap: wrap; gap: 8px; }

        /* ===================== MÓDULOS: um cartão para cada ===================== */
        .lista-modulos { grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 20px; }

        .item.modulo { display: grid; grid-template-rows: auto 1fr auto; border-radius: var(--raio-g); background-color: #fff; overflow: hidden; }
        .modulo-capa { position: relative; display: grid; place-items: center; height: 210px; background-color: #dde6fa; }
        .modulo-capa .ordem { position: absolute; top: 16px; right: 16px; }
        .modulo-capa .btn-mover { background-color: #fff; }
        .modulo-capa .btn-mover:hover { background-color: var(--azul); }
        .modulo-capa .btn-mover:disabled, .modulo-capa .btn-mover:disabled:hover { background-color: #eef1f8; }
        .item-img { width: 132px; height: 132px; object-fit: contain; transition: transform 0.6s var(--suave); }
        .item.modulo:hover .item-img { transform: scale(1.08) rotate(-2deg); }
        .item.modulo .item-texto { padding: 24px 26px 0; }
        .item-texto h2 { font-size: 25px; }
        .item-texto p { margin-top: 4px; color: var(--texto-2); font-size: 17px; line-height: 1.4; }
        .item.modulo .grupo-botoes { padding: 22px 26px 26px; }
        .btn-gerenciar { flex: 1 0 100%; min-height: 52px; background-color: var(--azul); color: #fff; font-size: 18px; }
        .btn-gerenciar:hover { background-color: var(--vermelho); }

        /* ===================== UM MÓDULO: abas Aulas e Quiz ===================== */
        .abas { display: none; gap: 6px; width: fit-content; margin-bottom: 28px; padding: 6px; border-radius: 999px; background-color: #fff; }
        .com-abas .abas { display: flex; }
        .abas button { padding: 12px 28px; border: none; border-radius: 999px; background: none; color: var(--azul); font-weight: 700; cursor: pointer; transition: background-color 0.3s, color 0.3s; }
        .abas button:hover { background-color: var(--azul-claro); }
        .abas button[aria-selected="true"] { background-color: var(--azul); color: #fff; }
        .com-abas .parte { display: none; }
        .com-abas .parte.visivel { display: block; animation: entrar 0.45s var(--suave) both; }

        .secao-titulo { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .parte + .parte .secao-titulo { margin-top: 40px; }
        .com-abas .parte .secao-titulo { margin-top: 0; }
        .secao-titulo h2 { font-size: 30px; font-weight: 800; }

        .linha { display: flex; align-items: center; gap: 20px; padding: 16px 20px; border-radius: var(--raio-m); background-color: #fff; }
        .linha .item-num { flex: none; width: 42px; height: 42px; display: grid; place-items: center; border-radius: 50%; background-color: var(--azul-claro); color: var(--azul); font-weight: 700; }
        .linha .item-texto { flex: 1; min-width: 0; }
        .linha h3 { font-size: 19px; line-height: 1.35; letter-spacing: 0; overflow-wrap: anywhere; }

        /* ===================== FORMULÁRIOS ===================== */
        .modal-box { max-width: 760px; }
        .img-atual { display: block; width: 96px; height: 96px; margin-bottom: 12px; padding: 10px; border-radius: var(--raio-m); object-fit: contain; background-color: var(--azul-suave); }
        .editor-conteudo { border: 1.5px solid #8d9bbd; border-radius: var(--raio-p); }
        .editor-conteudo .ql-toolbar { border: none; border-bottom: 1px solid var(--linha); }
        .editor-conteudo .ql-container { border: none; font-family: inherit; font-size: 18px; }
        /* O texto rola dentro do editor e os botões de formatação ficam sempre à vista */
        .editor-conteudo .ql-editor { min-height: 180px; max-height: 42vh; line-height: 1.6; }
        .editor-conteudo .ql-editor img { max-width: 100%; border-radius: 6px; }
        .editor-conteudo .ql-tooltip { z-index: 5; }
        .editor-conteudo .ql-tooltip input[type="text"] { width: 170px; min-height: 0; padding: 3px 5px; }

        .opcao-linha { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
        .opcao-linha input[type="radio"] { flex: none; width: 26px; height: 26px; min-height: 0; accent-color: var(--verde); cursor: pointer; }
        .btn-remover-opcao { flex: none; width: 44px; height: 44px; border: none; border-radius: 50%; background-color: #fdeaea; color: #9b2226; font-size: 22px; cursor: pointer; transition: background-color 0.2s, color 0.2s; }
        .btn-remover-opcao:hover { background-color: #9b2226; color: #fff; }

        @media (max-width: 700px) {
            .linha { flex-wrap: wrap; gap: 14px; padding: 18px; }
            .linha .item-texto { flex-basis: calc(100% - 60px); }
            .abas { width: 100%; }
            .abas button { flex: 1; padding-inline: 10px; }
        }

        @media (max-width: 480px) {
            .cabecalho .btn-cadastrar, .secao-titulo .btn-cadastrar { width: 100%; }
        }
    </style>
</head>
<body class="app">

    <?php $pagina = 'conteudo'; include 'menu.php'; ?>

    <main class="pagina">
        <?php if ($flash): ?>
            <p class="msg-feedback <?= $flash['tipo'] ?>" role="status"><?= htmlspecialchars($flash['texto']) ?></p>
        <?php endif; ?>

        <?php if ($curso_id_sel === 0): ?>
        <!-- ======================================================
             MODO: LISTA DE CURSOS
             ====================================================== -->
        <header class="cabecalho entra">
            <div>
                <h1>Conteúdo dos cursos</h1>
                <p>Crie e organize os cursos, aulas e perguntas de quiz da plataforma.</p>
            </div>
            <button type="button" class="btn-cadastrar" onclick="abrirModal('modalCriarCurso')">Novo Módulo</button>
        </header>

        <?php if (empty($cursos_lista)): ?>
            <p class="vazio">Nenhum curso cadastrado ainda.</p>
        <?php else: ?>
        <ol class="lista lista-modulos">
            <?php foreach ($cursos_lista as $i => $c): ?>
            <li class="item modulo entra" style="--i: <?= $i ?>">
                <div class="modulo-capa">
                <div class="ordem">
                    <form method="post"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="mover_curso">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <input type="hidden" name="direcao" value="cima">
                        <button type="submit" class="btn-acao btn-mover" title="Mover para cima" aria-label="Mover <?= htmlspecialchars($c['nome']) ?> para cima" <?= $i === 0 ? 'disabled' : '' ?>>&uarr;</button>
                    </form>
                    <form method="post"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="mover_curso">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <input type="hidden" name="direcao" value="baixo">
                        <button type="submit" class="btn-acao btn-mover" title="Mover para baixo" aria-label="Mover <?= htmlspecialchars($c['nome']) ?> para baixo" <?= $i === count($cursos_lista) - 1 ? 'disabled' : '' ?>>&darr;</button>
                    </form>
                </div>

                <img class="item-img" src="<?= htmlspecialchars($c['imagem']) ?>" alt="">
                </div>

                <div class="item-texto">
                    <h2><?= htmlspecialchars($c['nome']) ?></h2>
                    <p>
                        <?= (int) $c['total_aulas'] ?> <?= (int) $c['total_aulas'] === 1 ? 'aula' : 'aulas' ?>,
                        <?= (int) $c['total_perguntas'] ?> <?= (int) $c['total_perguntas'] === 1 ? 'pergunta' : 'perguntas' ?> no quiz
                    </p>
                    <div class="etiquetas">
                        <span class="etiqueta <?= (int) $c['ativo'] === 1 ? 'ativo' : 'inativo' ?>"><?= (int) $c['ativo'] === 1 ? 'Ativo' : 'Inativo' ?></span>
                        <?php if ((int) $c['certifica_conclusao'] === 1): ?>
                            <span class="etiqueta">Gera certificado</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grupo-botoes">
                    <a class="btn-acao btn-gerenciar" href="admin_cursos.php?curso_id=<?= (int) $c['id'] ?>">Gerenciar conteúdo</a>
                    <button type="button" class="btn-acao btn-editar"
                        data-id="<?= (int) $c['id'] ?>"
                        data-nome="<?= htmlspecialchars($c['nome'], ENT_QUOTES) ?>"
                        data-descricao="<?= htmlspecialchars($c['descricao'], ENT_QUOTES) ?>"
                        data-imagem="<?= htmlspecialchars($c['imagem'], ENT_QUOTES) ?>"
                        data-nota="<?= (int) $c['nota_minima_quiz'] ?>"
                        data-certifica="<?= (int) $c['certifica_conclusao'] ?>"
                        onclick="abrirModalEditarCurso(this)">Editar</button>
                    <form method="post"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="toggle_ativo_curso">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn-acao btn-toggle"><?= (int) $c['ativo'] === 1 ? 'Desativar' : 'Ativar' ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Excluir o curso \'<?= htmlspecialchars(addslashes($c['nome'])) ?>\'? Essa ação não pode ser desfeita.');">
                        <?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="excluir_curso">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn-acao btn-excluir">Excluir</button>
                    </form>
                </div>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>

        <!-- Modal: criar curso -->
        <div class="modal-overlay" id="modalCriarCurso">
            <div class="modal-box" role="dialog" aria-modal="true" aria-label="Novo curso">
                <div class="modal-topo">
                    <h2>Novo curso</h2>
                    <button type="button" class="btn-fechar-modal" onclick="fecharModal('modalCriarCurso')">Cancelar</button>
                </div>
                <p class="modal-sub">Depois de criar, use "Gerenciar conteúdo" para adicionar aulas e quiz.</p>
                <form method="post" enctype="multipart/form-data"><?php csrf_campo(); ?>
                    <input type="hidden" name="acao" value="criar_curso">
                    <div class="campo">
                        <label for="campo_1">Nome do curso</label>
                        <input id="campo_1" type="text" name="nome" maxlength="191" required>
                    </div>
                    <div class="campo">
                        <label for="campo_2">Descrição</label>
                        <textarea id="campo_2" name="descricao" required></textarea>
                    </div>
                    <div class="campo">
                        <label for="campo_3">Imagem de capa (escolha uma existente)</label>
                        <select id="campo_3" name="imagem_existente">
                            <option value="">Selecione</option>
                            <?php foreach ($imagens_disponiveis as $img): ?>
                                <option value="<?= htmlspecialchars($img) ?>"><?= htmlspecialchars($img) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label for="campo_4">Ou envie uma nova imagem</label>
                        <input id="campo_4" type="file" name="imagem_upload" accept=".jpg,.jpeg,.png,.gif,.webp">
                    </div>
                    <div class="campo">
                        <label for="campo_5">Nota mínima do quiz (%)</label>
                        <input id="campo_5" type="number" name="nota_minima_quiz" min="0" max="100" value="70">
                    </div>
                    <div class="campo-check">
                        <input type="checkbox" id="cc_certifica" name="certifica_conclusao" value="1">
                        <label for="cc_certifica">Concluir este curso libera o certificado final</label>
                    </div>
                    <div class="modal-acoes"><button type="submit" class="btn-salvar">Criar curso</button></div>
                </form>
            </div>
        </div>

        <!-- Modal: editar curso -->
        <div class="modal-overlay" id="modalEditarCurso">
            <div class="modal-box" role="dialog" aria-modal="true" aria-label="Editar curso">
                <div class="modal-topo">
                    <h2>Editar curso</h2>
                    <button type="button" class="btn-fechar-modal" onclick="fecharModal('modalEditarCurso')">Cancelar</button>
                </div>
                <form method="post" enctype="multipart/form-data"><?php csrf_campo(); ?>
                    <input type="hidden" name="acao" value="editar_curso">
                    <input type="hidden" name="id" id="ec_id">
                    <div class="campo">
                        <label for="ec_nome">Nome do curso</label>
                        <input type="text" name="nome" id="ec_nome" maxlength="191" required>
                    </div>
                    <div class="campo">
                        <label for="ec_descricao">Descrição</label>
                        <textarea name="descricao" id="ec_descricao" required></textarea>
                    </div>
                    <div class="campo">
                        <img class="img-atual" id="ec_imagem_atual" src="" alt="">
                        <label for="ec_imagem_existente">Imagem de capa</label>
                        <select name="imagem_existente" id="ec_imagem_existente">
                            <option value="">Selecione</option>
                            <?php foreach ($imagens_disponiveis as $img): ?>
                                <option value="<?= htmlspecialchars($img) ?>"><?= htmlspecialchars($img) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label for="campo_6">Ou envie uma nova imagem</label>
                        <input id="campo_6" type="file" name="imagem_upload" accept=".jpg,.jpeg,.png,.gif,.webp">
                    </div>
                    <div class="campo">
                        <label for="ec_nota">Nota mínima do quiz (%)</label>
                        <input type="number" name="nota_minima_quiz" id="ec_nota" min="0" max="100">
                    </div>
                    <div class="campo-check">
                        <input type="checkbox" id="ec_certifica" name="certifica_conclusao" value="1">
                        <label for="ec_certifica">Concluir este curso libera o certificado final</label>
                    </div>
                    <div class="modal-acoes"><button type="submit" class="btn-salvar">Salvar alterações</button></div>
                </form>
            </div>
        </div>

        <?php else: ?>
        <!-- ======================================================
             MODO: GESTÃO DE CONTEÚDO DE UM CURSO
             ====================================================== -->
        <a class="voltar" href="admin_cursos.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg> Todos os módulos</a>
        <header class="cabecalho entra">
            <div>
                <h1><?= htmlspecialchars($curso_atual['nome']) ?></h1>
                <p>Gerencie as aulas e o quiz final deste curso.</p>
            </div>
        </header>

        <?php if ($tem_progresso): ?>
            <p class="aviso-progresso">
                Alunos já concluíram aulas deste curso. Para não bagunçar o progresso salvo, você pode
                editar as aulas e criar novas, mas não excluir nem mudar a ordem.
            </p>
        <?php endif; ?>

        <div id="partes" data-curso="<?= $curso_id_sel ?>">
        <div class="abas" role="tablist" aria-label="Conteúdo do módulo">
            <button type="button" role="tab" id="abaAulas" aria-controls="parteAulas">Aulas (<?= count($aulas) ?>)</button>
            <button type="button" role="tab" id="abaQuiz" aria-controls="parteQuiz">Quiz (<?= count($perguntas) ?>)</button>
        </div>

        <!-- ---------- AULAS ---------- -->
        <section class="parte" id="parteAulas" aria-labelledby="tituloAulas">
        <div class="secao-titulo">
            <h2 id="tituloAulas">Aulas</h2>
            <button type="button" class="btn-cadastrar" onclick="abrirModalNovaAula()">Nova aula</button>
        </div>
        <?php if (empty($aulas)): ?>
            <p class="vazio">Nenhuma aula cadastrada ainda.</p>
        <?php else: ?>
        <ol class="lista">
            <?php foreach ($aulas as $i => $a): ?>
            <li class="linha">
                <span class="item-num"><?= $a['ordem'] ?></span>
                <div class="item-texto">
                    <h3><?= htmlspecialchars($a['titulo']) ?></h3>
                    <?php if ($a['midia_tipo'] !== 'nenhuma'): ?>
                        <p>Com <?= $a['midia_tipo'] === 'video' ? 'vídeo' : 'imagem' ?></p>
                    <?php endif; ?>
                </div>
                <?php if (!$tem_progresso): ?>
                <div class="ordem">
                    <form method="post"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="mover_aula">
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                        <input type="hidden" name="direcao" value="cima">
                        <button type="submit" class="btn-acao btn-mover" title="Mover para cima" aria-label="Mover a aula <?= $a['ordem'] ?> para cima" <?= $i === 0 ? 'disabled' : '' ?>>&uarr;</button>
                    </form>
                    <form method="post"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="mover_aula">
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                        <input type="hidden" name="direcao" value="baixo">
                        <button type="submit" class="btn-acao btn-mover" title="Mover para baixo" aria-label="Mover a aula <?= $a['ordem'] ?> para baixo" <?= $i === count($aulas) - 1 ? 'disabled' : '' ?>>&darr;</button>
                    </form>
                </div>
                <?php endif; ?>
                <div class="grupo-botoes">
                    <button type="button" class="btn-acao btn-editar"
                        data-id="<?= (int) $a['id'] ?>"
                        data-titulo="<?= htmlspecialchars($a['titulo'], ENT_QUOTES) ?>"
                        data-conteudo="<?= htmlspecialchars($a['conteudo'], ENT_QUOTES) ?>"
                        data-midia-tipo="<?= $a['midia_tipo'] ?>"
                        data-midia-arquivo="<?= htmlspecialchars((string) $a['midia_arquivo'], ENT_QUOTES) ?>"
                        onclick="abrirModalEditarAula(this)">Editar</button>
                    <?php if (!$tem_progresso): ?>
                    <form method="post" onsubmit="return confirm('Excluir esta aula?');"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="excluir_aula">
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                        <button type="submit" class="btn-acao btn-excluir">Excluir</button>
                    </form>
                    <?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>

        </section>

        <!-- ---------- QUIZ ---------- -->
        <section class="parte" id="parteQuiz" aria-labelledby="tituloQuiz">
        <div class="secao-titulo">
            <h2 id="tituloQuiz">Quiz final</h2>
            <button type="button" class="btn-cadastrar" onclick="abrirModalNovaPergunta()">Nova pergunta</button>
        </div>
        <?php if (empty($perguntas)): ?>
            <p class="vazio">Nenhuma pergunta cadastrada. Este curso não vai exigir quiz até que você cadastre pelo menos uma.</p>
        <?php else: ?>
        <ol class="lista">
            <?php foreach ($perguntas as $i => $p): ?>
            <li class="linha">
                <span class="item-num"><?= $i + 1 ?></span>
                <div class="item-texto">
                    <h3><?= htmlspecialchars($p['enunciado']) ?></h3>
                    <p><?= count($p['opcoes']) ?> opções</p>
                </div>
                <div class="grupo-botoes">
                    <button type="button" class="btn-acao btn-editar"
                        data-id="<?= (int) $p['id'] ?>"
                        data-enunciado="<?= htmlspecialchars($p['enunciado'], ENT_QUOTES) ?>"
                        data-opcoes='<?= htmlspecialchars(json_encode($p['opcoes']), ENT_QUOTES) ?>'
                        onclick="abrirModalEditarPergunta(this)">Editar</button>
                    <form method="post" onsubmit="return confirm('Excluir esta pergunta?');"><?php csrf_campo(); ?>
                        <input type="hidden" name="acao" value="excluir_pergunta">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                        <button type="submit" class="btn-acao btn-excluir">Excluir</button>
                    </form>
                </div>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>

        </section>
        </div>

        <!-- Modal: criar aula -->
        <div class="modal-overlay" id="modalCriarAula">
            <div class="modal-box" role="dialog" aria-modal="true" aria-label="Nova aula">
                <div class="modal-topo">
                    <h2>Nova aula</h2>
                    <button type="button" class="btn-fechar-modal" onclick="fecharModal('modalCriarAula')">Cancelar</button>
                </div>
                <form method="post" enctype="multipart/form-data" id="form-criar-aula"><?php csrf_campo(); ?>
                    <input type="hidden" name="acao" value="criar_aula">
                    <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                    <div class="campo">
                        <label for="campo_7">Título da aula</label>
                        <input id="campo_7" type="text" name="titulo" maxlength="255" required>
                    </div>
                    <div class="campo">
                        <span class="rotulo">Conteúdo</span>
                        <div class="editor-conteudo"><div id="ca_editor"></div></div>
                        <textarea name="conteudo" id="ca_conteudo" style="display:none"></textarea>
                    </div>
                    <div class="campo">
                        <label for="campo_8">Imagem ou vídeo (opcional)</label>
                        <input id="campo_8" type="file" name="midia" accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.webm">
                        <p class="campo-dica">Imagem até 5MB, vídeo até 35MB.</p>
                    </div>
                    <div class="modal-acoes"><button type="submit" class="btn-salvar">Criar aula</button></div>
                </form>
            </div>
        </div>

        <!-- Modal: editar aula -->
        <div class="modal-overlay" id="modalEditarAula">
            <div class="modal-box" role="dialog" aria-modal="true" aria-label="Editar aula">
                <div class="modal-topo">
                    <h2>Editar aula</h2>
                    <button type="button" class="btn-fechar-modal" onclick="fecharModal('modalEditarAula')">Cancelar</button>
                </div>
                <form method="post" enctype="multipart/form-data" id="form-editar-aula"><?php csrf_campo(); ?>
                    <input type="hidden" name="acao" value="editar_aula">
                    <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                    <input type="hidden" name="id" id="ea_id">
                    <div class="campo">
                        <label for="ea_titulo">Título da aula</label>
                        <input type="text" name="titulo" id="ea_titulo" maxlength="255" required>
                    </div>
                    <div class="campo">
                        <span class="rotulo">Conteúdo</span>
                        <div class="editor-conteudo"><div id="ea_editor"></div></div>
                        <textarea name="conteudo" id="ea_conteudo" style="display:none"></textarea>
                    </div>
                    <div class="campo" id="ea_midia_atual_wrap">
                        <span class="rotulo">Mídia atual</span>
                        <p class="campo-dica" id="ea_midia_atual_texto">Nenhuma</p>
                        <div class="campo-check">
                            <input type="checkbox" id="ea_remover_midia" name="remover_midia" value="1">
                            <label for="ea_remover_midia">Remover mídia atual</label>
                        </div>
                    </div>
                    <div class="campo">
                        <label for="campo_9">Substituir por imagem ou vídeo (opcional)</label>
                        <input id="campo_9" type="file" name="midia" accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.webm">
                        <p class="campo-dica">Imagem até 5MB, vídeo até 35MB.</p>
                    </div>
                    <div class="modal-acoes"><button type="submit" class="btn-salvar">Salvar alterações</button></div>
                </form>
            </div>
        </div>

        <!-- Modal: criar/editar pergunta (compartilhado, JS ajusta título e ação) -->
        <div class="modal-overlay" id="modalPergunta">
            <div class="modal-box" role="dialog" aria-modal="true" aria-label="Nova pergunta">
                <div class="modal-topo">
                    <h2 id="pg_titulo_modal">Nova pergunta</h2>
                    <button type="button" class="btn-fechar-modal" onclick="fecharModal('modalPergunta')">Cancelar</button>
                </div>
                <form method="post" id="form-pergunta"><?php csrf_campo(); ?>
                    <input type="hidden" name="acao" id="pg_acao" value="criar_pergunta">
                    <input type="hidden" name="curso_id" value="<?= $curso_id_sel ?>">
                    <input type="hidden" name="id" id="pg_id" value="0">
                    <div class="campo">
                        <label for="pg_enunciado">Enunciado</label>
                        <textarea name="enunciado" id="pg_enunciado" required></textarea>
                    </div>
                    <div class="campo">
                        <span class="rotulo">Opções (marque a correta)</span>
                        <div id="pg_opcoes_container"></div>
                        <button type="button" class="btn-add-opcao" onclick="adicionarOpcao()">+ Adicionar opção</button>
                    </div>
                    <div class="modal-acoes"><button type="submit" class="btn-salvar">Salvar pergunta</button></div>
                </form>
            </div>
        </div>

        <?php endif; ?>
    </main>

    <template id="template-opcao">
        <div class="opcao-linha">
            <input type="radio" name="correta" value="0" aria-label="Esta é a opção correta">
            <input type="text" name="opcoes[]" placeholder="Texto da opção" aria-label="Texto da opção" maxlength="500">
            <button type="button" class="btn-remover-opcao" aria-label="Remover opção" onclick="this.parentElement.remove()">&times;</button>
        </div>
    </template>

    <script src="libs/quill/quill.js"></script>
    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        // ===== Abas Aulas e Quiz (lembra a última aberta em cada módulo) =====
        const partes = document.getElementById('partes');
        if (partes) {
            const abas = Array.from(partes.querySelectorAll('[role="tab"]'));
            const chave = 'aba-modulo-' + partes.dataset.curso;
            const abrirAba = function (aba) {
                abas.forEach(function (a) {
                    const aberta = a === aba;
                    a.setAttribute('aria-selected', aberta);
                    a.tabIndex = aberta ? 0 : -1;
                    document.getElementById(a.getAttribute('aria-controls')).classList.toggle('visivel', aberta);
                });
                sessionStorage.setItem(chave, aba.id);
            };
            abas.forEach(function (aba, i) {
                aba.addEventListener('click', function () { abrirAba(aba); });
                aba.addEventListener('keydown', function (e) {
                    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                    const outra = abas[(i + 1) % abas.length];
                    abrirAba(outra);
                    outra.focus();
                });
            });
            partes.classList.add('com-abas');
            abrirAba(document.getElementById(sessionStorage.getItem(chave)) || abas[0]);
        }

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
            janela.querySelector('.campo input, .campo textarea').focus();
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

        function abrirModal(id) { mostrarJanela(document.getElementById(id)); }
        function fecharModal(id) { esconderJanela(document.getElementById(id)); }

        function abrirModalEditarCurso(btn) {
            document.getElementById('ec_id').value = btn.dataset.id;
            document.getElementById('ec_nome').value = btn.dataset.nome;
            document.getElementById('ec_descricao').value = btn.dataset.descricao;
            document.getElementById('ec_imagem_existente').value = btn.dataset.imagem;
            document.getElementById('ec_imagem_atual').src = btn.dataset.imagem;
            document.getElementById('ec_nota').value = btn.dataset.nota;
            document.getElementById('ec_certifica').checked = btn.dataset.certifica === '1';
            abrirModal('modalEditarCurso');
        }

        /* -------- Editor de texto rico (Quill) para o conteúdo das aulas -------- */
        const QUILL_TOOLBAR = [
            [{ header: [2, 3, 4, false] }],
            ['bold', 'italic'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['blockquote', 'link', 'image'],
            ['clean'],
        ];

        // O Quill 2 já tem um módulo "uploader" que recebe a imagem tanto do botão
        // da barra quanto de colar (Ctrl+V) ou arrastar um arquivo para o editor.
        // Em vez de deixar no padrão dele (que embutiria a imagem em base64 no
        // texto), a função abaixo envia o arquivo para admin_upload_imagem_editor.php
        // (mesma validação dos outros uploads) e insere só a URL do arquivo salvo.
        function uploaderHandler(range, files) {
            const quill = this.quill;
            let posicao = range.index;

            function enviarProximo(i) {
                if (i >= files.length) return;
                const formData = new FormData();
                formData.append('imagem', files[i]);
                fetch('admin_upload_imagem_editor.php', { method: 'POST', body: formData, headers: { 'X-CSRF-Token': <?= json_encode(csrf_token()) ?> } })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data.url) {
                            quill.insertEmbed(posicao, 'image', data.url, 'user');
                            quill.setSelection(posicao + 1);
                            posicao++;
                        } else {
                            alert(data.erro || 'Não foi possível enviar a imagem.');
                        }
                    })
                    .catch(function () {
                        alert('Falha ao enviar a imagem. Tente novamente.');
                    })
                    .finally(function () { enviarProximo(i + 1); });
            }
            enviarProximo(0);
        }

        function criarOpcoesQuill() {
            return {
                theme: 'snow',
                modules: {
                    toolbar: QUILL_TOOLBAR,
                    uploader: {
                        mimetypes: ['image/png', 'image/jpeg', 'image/gif', 'image/webp'],
                        handler: uploaderHandler,
                    },
                },
            };
        }

        let quillCriarAula = null;
        let quillEditarAula = null;
        if (document.getElementById('ca_editor')) {
            quillCriarAula = new Quill('#ca_editor', criarOpcoesQuill());
        }
        if (document.getElementById('ea_editor')) {
            quillEditarAula = new Quill('#ea_editor', criarOpcoesQuill());
        }

        // Antes de enviar, copia o HTML montado pelo Quill para o campo de verdade do formulário
        document.getElementById('form-criar-aula')?.addEventListener('submit', function () {
            document.getElementById('ca_conteudo').value = quillCriarAula.root.innerHTML;
        });
        document.getElementById('form-editar-aula')?.addEventListener('submit', function () {
            document.getElementById('ea_conteudo').value = quillEditarAula.root.innerHTML;
        });

        function abrirModalNovaAula() {
            if (quillCriarAula) quillCriarAula.setText('');
            abrirModal('modalCriarAula');
        }

        function abrirModalEditarAula(btn) {
            document.getElementById('ea_id').value = btn.dataset.id;
            document.getElementById('ea_titulo').value = btn.dataset.titulo;
            if (quillEditarAula) quillEditarAula.root.innerHTML = btn.dataset.conteudo;
            document.getElementById('ea_remover_midia').checked = false;
            const tipo = btn.dataset.midiaTipo;
            const arquivo = btn.dataset.midiaArquivo;
            document.getElementById('ea_midia_atual_texto').textContent =
                (tipo === 'nenhuma' || !arquivo) ? 'Nenhuma' : (tipo === 'imagem' ? 'Imagem: ' : 'Vídeo: ') + arquivo;
            abrirModal('modalEditarAula');
        }

        /* -------- Perguntas do quiz: linhas de opção dinâmicas -------- */
        function adicionarOpcao(texto, marcada) {
            const tpl = document.getElementById('template-opcao').content.cloneNode(true);
            if (texto) tpl.querySelector('input[type=text]').value = texto;
            if (marcada) tpl.querySelector('input[type=radio]').checked = true;
            document.getElementById('pg_opcoes_container').appendChild(tpl);
        }

        function abrirModalNovaPergunta() {
            document.getElementById('pg_titulo_modal').textContent = 'Nova pergunta';
            document.getElementById('pg_acao').value = 'criar_pergunta';
            document.getElementById('pg_id').value = '0';
            document.getElementById('pg_enunciado').value = '';
            document.getElementById('pg_opcoes_container').innerHTML = '';
            adicionarOpcao(); adicionarOpcao(); adicionarOpcao(); adicionarOpcao();
            abrirModal('modalPergunta');
        }

        function abrirModalEditarPergunta(btn) {
            document.getElementById('pg_titulo_modal').textContent = 'Editar pergunta';
            document.getElementById('pg_acao').value = 'editar_pergunta';
            document.getElementById('pg_id').value = btn.dataset.id;
            document.getElementById('pg_enunciado').value = btn.dataset.enunciado;
            document.getElementById('pg_opcoes_container').innerHTML = '';
            const opcoes = JSON.parse(btn.dataset.opcoes);
            opcoes.forEach(function (o) {
                adicionarOpcao(o.texto, o.correta === '1' || o.correta === 1);
            });
            abrirModal('modalPergunta');
        }

        // Renumera os valores dos radios (0..N-1) na ordem atual das linhas antes de enviar,
        // já que linhas podem ser adicionadas/removidas dinamicamente.
        document.getElementById('form-pergunta')?.addEventListener('submit', function () {
            const linhas = document.querySelectorAll('#pg_opcoes_container .opcao-linha');
            linhas.forEach(function (linha, idx) {
                linha.querySelector('input[type=radio]').value = idx;
            });
        });
    </script>
</body>
</html>
