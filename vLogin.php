<?php
    require_once __DIR__ . '/lib_sessao.php';

    if (isset($_POST['submit']) && !empty($_POST['user']) && !empty($_POST['pass'])) {

        include_once('config.php');
        include_once('lib_csrf.php');
        csrf_validar();

        $user = trim($_POST['user']);
        $pass = $_POST['pass'];

        /* Prepared statement: evita SQL injection.
           Buscamos o aluno só pelo usuário e conferimos a senha no PHP. */
        $sql = "SELECT id, nome, user, pass, adm, trocar_senha FROM alunos WHERE user = ? LIMIT 1";
        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("s", $user);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $aluno = $result->fetch_assoc();

            $senha_ok    = false;
            $hash_no_bd  = $aluno['pass'];

            /* A senha no banco está com hash? (começa com $2y$, $argon, etc.) */
            $eh_hash = (strlen($hash_no_bd) > 0 && $hash_no_bd[0] === '$');

            if ($eh_hash) {
                // Caminho novo e seguro
                $senha_ok = password_verify($pass, $hash_no_bd);
            } else {
                /* Caminho de MIGRAÇÃO: senha antiga em texto puro.
                   Se bater, criamos o hash agora e atualizamos o banco,
                   para que no próximo login já use o formato seguro. */
                if ($pass === $hash_no_bd) {
                    $senha_ok = true;
                    $novo_hash = password_hash($pass, PASSWORD_DEFAULT);
                    $up = $conexao->prepare("UPDATE alunos SET pass = ? WHERE id = ?");
                    $up->bind_param("si", $novo_hash, $aluno['id']);
                    $up->execute();
                }
            }

            if ($senha_ok) {
                // Login válido: guarda os dados na sessão
                session_regenerate_id(true);
                $_SESSION['aluno_id']     = $aluno['id'];
                $_SESSION['aluno_nome']   = $aluno['nome'];
                $_SESSION['aluno_user']   = $aluno['user'];
                $_SESSION['adm']          = $aluno['adm'];
                $_SESSION['trocar_senha'] = (int)$aluno['trocar_senha'];

                // Registra a data/hora deste login (usado no painel do admin e na
                // limpeza automática de contas inativas há mais de 30 dias).
                $up = $conexao->prepare("UPDATE alunos SET ultimo_login = NOW() WHERE id = ?");
                $up->bind_param("i", $aluno['id']);
                $up->execute();

                header('Location: dashboard.php');
                exit;
            }
        }

        // Usuário ou senha incorretos: volta para a home reabrindo o modal
        header('Location: index.php?erro=1');
        exit;

    } else {
        header('Location: index.php');
        exit;
    }
?>
