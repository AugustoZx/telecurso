-- ATENÇÃO
-- NÃO SE ESQUEÇA DE CRIAR O BANCO DE DADOS ANTES DE IMPORTAR ESTE ARQUIVO SQL, POIS ELE NÃO CRIA O BANCO DE DADOS AUTOMATICAMENTE.
-- DB APENAS COM 1 USUÁRIO ADMINISTRADOR PARA TESTES (USUÁRIO = adm_teste / SENHA = 123, SERÁ NECESSÁRIO ALTERAR SENHA APÓS PRIMEIRO LOGIN)
-- ESTE ARQUIVO JÁ INCLUI O SCHEMA COMPLETO: alunos/aulas_concluidas/certificados/quiz_resultados (progresso e contas)
-- E cursos/aulas/quiz_perguntas/quiz_opcoes (conteúdo editável pelo painel admin_cursos.php). Uma importação só é suficiente.
-- Inclui as 2 aulas já cadastradas do módulo "Informática Básica" (Conhecendo o computador / Como ligar e desligar o computador).

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Tempo de geração: 31/07/2026
-- Versão do servidor: 10.4.32-MariaDB
-- Versão do PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `curso_tele`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `alunos`
--

CREATE TABLE `alunos` (
  `id` int(11) NOT NULL,
  `user` varchar(25) NOT NULL,
  `pass` varchar(255) NOT NULL,
  `trocar_senha` tinyint(1) NOT NULL DEFAULT 1,
  `nome` varchar(164) NOT NULL,
  `cpf` varchar(15) NOT NULL,
  `data_nasc` date NOT NULL,
  `adm` tinyint(1) NOT NULL DEFAULT 0,
  `aula` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `alunos`
--

INSERT INTO `alunos` (`id`, `user`, `pass`, `trocar_senha`, `nome`, `cpf`, `data_nasc`, `adm`, `aula`) VALUES
(1, 'adm_teste', '123', 1, 'DB Teste', '000.000.000.00', '2000-01-01', 1, 1);

-- --------------------------------------------------------

--
-- Estrutura para tabela `aulas_concluidas`
--

CREATE TABLE `aulas_concluidas` (
  `id` int(11) NOT NULL,
  `aluno_id` int(11) NOT NULL,
  `curso_id` varchar(50) NOT NULL,
  `aula_num` int(11) NOT NULL,
  `data` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `certificados`
--

CREATE TABLE `certificados` (
  `id` int(11) NOT NULL,
  `codigo` varchar(30) NOT NULL,
  `aluno_id` int(11) NOT NULL,
  `curso_id` varchar(50) NOT NULL,
  `data_emissao` datetime DEFAULT current_timestamp(),
  `arquivo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `quiz_resultados`
--

CREATE TABLE `quiz_resultados` (
  `id` int(11) NOT NULL,
  `aluno_id` int(11) NOT NULL,
  `curso_id` varchar(50) NOT NULL,
  `acertos` int(11) NOT NULL,
  `total` int(11) NOT NULL,
  `percentual` decimal(5,2) NOT NULL,
  `aprovado` tinyint(1) NOT NULL DEFAULT 0,
  `data` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `alunos`
--
ALTER TABLE `alunos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user` (`user`),
  ADD UNIQUE KEY `cpf` (`cpf`);

--
-- Índices de tabela `aulas_concluidas`
--
ALTER TABLE `aulas_concluidas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_aluno_curso_aula` (`aluno_id`,`curso_id`,`aula_num`);

--
-- Índices de tabela `certificados`
--
ALTER TABLE `certificados`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`),
  ADD KEY `aluno_id` (`aluno_id`);

--
-- Índices de tabela `quiz_resultados`
--
ALTER TABLE `quiz_resultados`
  ADD PRIMARY KEY (`id`),
  ADD KEY `aluno_curso` (`aluno_id`,`curso_id`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `alunos`
--
ALTER TABLE `alunos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de tabela `aulas_concluidas`
--
ALTER TABLE `aulas_concluidas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `certificados`
--
ALTER TABLE `certificados`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `quiz_resultados`
--
ALTER TABLE `quiz_resultados`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `aulas_concluidas`
--
ALTER TABLE `aulas_concluidas`
  ADD CONSTRAINT `fk_aluno` FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `certificados`
--
ALTER TABLE `certificados`
  ADD CONSTRAINT `certificados_ibfk_1` FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `quiz_resultados`
--
ALTER TABLE `quiz_resultados`
  ADD CONSTRAINT `fk_quiz_aluno` FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`) ON DELETE CASCADE;
COMMIT;

-- --------------------------------------------------------
-- ============================================================
-- Schema v2: cursos/aulas/quiz editáveis pelo painel admin_cursos.php
-- ------------------------------------------------------------
-- Tabelas ADITIVAS: não alteram alunos, aulas_concluidas,
-- certificados nem quiz_resultados (definidas acima).
--
-- cursos.slug guarda o MESMO valor usado como curso_id em
-- aulas_concluidas/certificados/quiz_resultados (ex.: 'informatica',
-- 'word', 'excel'), para que o progresso dos alunos continue
-- batendo sem precisar migrar essas tabelas.
-- ============================================================

CREATE TABLE `cursos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(50) NOT NULL,
  `nome` varchar(191) NOT NULL,
  `descricao` text NOT NULL,
  `imagem` varchar(255) NOT NULL,
  `ordem` int(11) NOT NULL DEFAULT 0,
  `nota_minima_quiz` tinyint(3) unsigned NOT NULL DEFAULT 70,
  `certifica_conclusao` tinyint(1) NOT NULL DEFAULT 0,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `cursos`
-- (os 3 módulos da trilha; as aulas de cada um são cadastradas pelo
-- painel admin_cursos.php)
--

INSERT INTO `cursos` (`id`, `slug`, `nome`, `descricao`, `imagem`, `ordem`, `nota_minima_quiz`, `certifica_conclusao`, `ativo`) VALUES
(1, 'informatica', 'Informática Básica', 'Conhecimentos fundamentais sobre o uso de computadores: navegação na internet, uso de programas e conceitos básicos de segurança.', 'img/computer.png', 1, 70, 0, 1),
(2, 'word', 'Microsoft Word', 'Editor de texto para criar, editar e formatar documentos de forma fácil e eficiente.', 'img/microsoft-word.png', 2, 70, 0, 1),
(3, 'excel', 'Microsoft Excel', 'Planilha eletrônica para organizar, calcular e analisar dados com tabelas, gráficos e fórmulas.', 'img/microsoft-exel.png', 3, 70, 1, 1);

ALTER TABLE `cursos` AUTO_INCREMENT = 4;

CREATE TABLE `aulas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `curso_id` int(11) NOT NULL,
  `ordem` int(11) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `conteudo` mediumtext NOT NULL,
  `midia_tipo` enum('nenhuma','imagem','video') NOT NULL DEFAULT 'nenhuma',
  `midia_arquivo` varchar(255) DEFAULT NULL,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_curso_ordem` (`curso_id`,`ordem`),
  CONSTRAINT `fk_aula_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `aulas`
-- (as 2 aulas já cadastradas do módulo "Informática Básica")
--

INSERT INTO `aulas` (`id`, `curso_id`, `ordem`, `titulo`, `conteudo`, `midia_tipo`, `midia_arquivo`, `criado_em`, `atualizado_em`) VALUES
(1, 1, 1, 'Conhecendo o computador', '<h2>Objetivo</h2><p>Conhecer os principais equipamentos utilizados em um computador.</p><p><br></p><h2>Principais componentes do computador</h2><p><img src=\"uploads/aulas/226b0a795dbae7121f2d67be30cd5a19.png\"></p><h3>Monitor</h3><p>O monitor é a tela do computador. Nele podemos visualizar textos, imagens, vídeos, programas e todas as atividades realizadas no computador.</p><h3>Gabinete</h3><p>O gabinete é a estrutura que guarda os principais componentes responsáveis pelo funcionamento do computador. É nele que geralmente encontramos o botão de ligar e algumas entradas para conectar equipamentos.</p><h3>Teclado</h3><p>O teclado é utilizado para digitar letras, números, símbolos e comandos. Ele possui teclas importantes, como Enter, Espaço, Shift e Backspace.</p><h3>Mouse</h3><p>O mouse permite movimentar o ponteiro na tela. Com ele, podemos clicar, selecionar, abrir programas, arrastar objetos e utilizar diferentes funções do computador.</p><h3>Impressora</h3><p>A impressora é utilizada para passar informações do computador para o papel. Com ela, podemos imprimir textos, documentos, imagens e outros materiais.</p><h3>Entrada USB</h3><p>A entrada USB é utilizada para conectar diferentes dispositivos ao computador, como pendrives, teclados, mouses, celulares e impressoras.</p><h3>Pendrive</h3><p>O pendrive é um pequeno dispositivo utilizado para armazenar e transportar arquivos, como documentos, imagens, vídeos e músicas. Ele é conectado ao computador por meio de uma entrada USB.</p><h3>Notebook</h3><p>O notebook é um computador portátil. Ele reúne tela, teclado, mouse sensível ao toque e componentes internos em um único equipamento. Também pode funcionar com bateria.</p>', 'nenhuma', NULL, '2026-07-31 14:52:04', '2026-07-31 16:41:04'),
(2, 1, 2, 'Como ligar e desligar o computador', '<h2>Objetivo</h2><p>Aprender a ligar e desligar o computador corretamente.</p><p><br></p><h2>Botão de ligar</h2><p>O botão de ligar é utilizado para iniciar o computador.</p><p>Geralmente, ele possui o símbolo de um círculo com um pequeno traço na parte superior.</p><p>Nos computadores de mesa, esse botão costuma ficar na parte da frente do gabinete. Nos notebooks, ele pode ficar próximo ao teclado ou na lateral do aparelho.</p><p>Para ligar o computador, pressione o botão apenas uma vez e aguarde o sistema iniciar.</p><blockquote><strong>Importante:</strong> não é necessário apertar o botão várias vezes.</blockquote><p><br></p><h2>Tela de login</h2><p>Após o computador iniciar, aparecerá a tela de login.</p><p><img src=\"uploads/aulas/17550ce9d9b0681e966684237e98d0cb.png\"></p><p>Essa tela permite que o usuário acesse o computador utilizando sua conta.</p><p>Dependendo da configuração, poderá ser necessário informar:</p><ol><li data-list=\"bullet\">Nome de usuário;</li><li data-list=\"bullet\">Senha;</li><li data-list=\"bullet\">Código PIN.</li></ol><p>Depois de digitar a senha ou o PIN, pressione a tecla <strong>Enter</strong> ou clique no botão indicado na tela.</p><p>Em alguns computadores, não é necessário usar senha. Nesse caso, basta clicar no nome do usuário ou aguardar a abertura da área de trabalho.</p><p><br></p><h2>Botão Iniciar</h2><p>O botão Iniciar fica localizado na barra de tarefas, normalmente na parte inferior da tela.</p><p><img src=\"uploads/aulas/9ea077db1d2b85d2e6450d7553b619ba.jpg\"></p><p>Ele é representado pelo símbolo do Windows.</p><p>Por meio do botão Iniciar, é possível:</p><ol><li data-list=\"bullet\">Abrir programas;</li><li data-list=\"bullet\">Pesquisar arquivos;</li><li data-list=\"bullet\">Acessar configurações;</li><li data-list=\"bullet\">Reiniciar o computador;</li><li data-list=\"bullet\">Desligar o computador.</li></ol><p>Para abrir o menu, clique uma vez no botão Iniciar.</p><p><br></p><h2>Opção Desligar</h2><p>A opção Desligar encerra os programas e desliga completamente o computador.</p><p>Antes de desligar, salve os arquivos que estiver utilizando para evitar a perda de informações.</p><h3>Passo a passo</h3><ol><li data-list=\"ordered\">Clique no botão <strong>Iniciar</strong>.<img src=\"uploads/aulas/a70f362718b6fe78e7e54d48c16e9dd9.jpg\"></li><li data-list=\"ordered\">Clique no símbolo de energia.<img src=\"uploads/aulas/2e40c7b80bc3dc416accf652c9a4d2b7.jpg\"></li><li data-list=\"ordered\">Clique em <strong>Desligar</strong>.<img src=\"uploads/aulas/a8f13984650a26feaa101fa417a70678.jpg\"></li><li data-list=\"ordered\">Aguarde até que a tela e o computador sejam desligados completamente.</li></ol><blockquote><strong>Atenção:</strong> não retire o computador da tomada enquanto ele estiver ligado.</blockquote><p><br></p><h2>Opção Reiniciar</h2><p>A opção Reiniciar desliga e liga o computador automaticamente.</p><p>Ela pode ser utilizada quando:</p><ol><li data-list=\"bullet\">O computador estiver muito lento;</li><li data-list=\"bullet\">Um programa não estiver funcionando corretamente;</li><li data-list=\"bullet\">Uma atualização solicitar a reinicialização;</li><li data-list=\"bullet\">For necessário corrigir algum problema simples.</li></ol><h3>Passo a passo</h3><ol><li data-list=\"ordered\">Clique no botão <strong>Iniciar</strong>.<img src=\"uploads/aulas/f4075495a9d78dbd8cd12420dd1900d6.jpg\"></li><li data-list=\"ordered\">Clique no símbolo de energia.<img src=\"uploads/aulas/9bab7bda6f2df400118b46a087059fab.jpg\"></li><li data-list=\"ordered\">Clique em <strong>Reiniciar</strong>.<img src=\"uploads/aulas/18afc73c759246e2458daf93513dd69e.jpg\"></li><li data-list=\"ordered\">Aguarde o computador desligar e iniciar novamente.</li></ol><p>Durante a reinicialização, não pressione o botão de ligar e não retire o computador da tomada.</p>', 'nenhuma', NULL, '2026-07-31 15:55:47', '2026-07-31 16:43:28');

ALTER TABLE `aulas` AUTO_INCREMENT = 3;

CREATE TABLE `quiz_perguntas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `curso_id` int(11) NOT NULL,
  `enunciado` text NOT NULL,
  `ordem` int(11) NOT NULL DEFAULT 0,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_pergunta_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `quiz_opcoes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pergunta_id` int(11) NOT NULL,
  `texto` varchar(500) NOT NULL,
  `correta` tinyint(1) NOT NULL DEFAULT 0,
  `ordem` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_opcao_pergunta` FOREIGN KEY (`pergunta_id`) REFERENCES `quiz_perguntas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
