-- ============================================================
-- Migração: registra o último login de cada aluno.
-- Usado no painel e na limpeza automática de contas inativas
-- (mais de 30 dias sem acessar). Rode UMA vez no phpMyAdmin
-- da hospedagem, no banco do site.
-- Para linhas já existentes, o valor fica com a data de agora.
-- ============================================================
ALTER TABLE `alunos`
  ADD COLUMN `ultimo_login` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `aula`;
