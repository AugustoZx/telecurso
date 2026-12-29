# Telecurso

Site de cursos de informática do Telecentro da Obra Social Dom Bosco (Itaquera, São Paulo). Foi pensado para quem está começando do zero: textos grandes, aulas passo a passo e um módulo de cada vez.

![Página inicial do site](img/preview_site.jpg)

![Painel do aluno, com o módulo atual e o caminho das aulas](img/preview_painel.jpg)

## Funcionalidades

**Aluno**

- Painel com o módulo atual, a próxima aula e o progresso no curso
- Aulas com texto, imagens e vídeo
- Quiz no fim do módulo, com uma pergunta por vez e ordem sorteada a cada tentativa
- O próximo módulo só abre depois de concluir as aulas e passar no quiz
- Troca de senha obrigatória no primeiro acesso

**Administração**

- Cadastro, edição, busca e exclusão de alunos
- Progresso de cada aluno por módulo, com opção de resetar as aulas ou só o quiz
- Criação e organização de módulos, aulas e perguntas, com editor de texto
- Nota mínima do quiz definida em cada módulo
- Certificado de conclusão em PDF

## Tecnologias

- PHP e MySQL/MariaDB, sem framework
- HTML, CSS e JavaScript puros
- [Quill](https://quilljs.com/) no editor das aulas
- [FPDF](http://www.fpdf.org/) nos certificados

As duas bibliotecas já estão no repositório, então não é preciso rodar o Composer.

## Como instalar

Você precisa do [XAMPP](https://www.apachefriends.org/pt_br/index.html). O projeto é desenvolvido com PHP 8.2 e MariaDB 10.4.

1. Baixe o projeto dentro da pasta `htdocs` do XAMPP:

   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/AugustoZx/telecurso.git
   ```

2. No painel do XAMPP, ligue o **Apache** e o **MySQL**.
3. Abra o [phpMyAdmin](http://localhost/phpmyadmin) e crie um banco chamado `curso_tele`, com o agrupamento `utf8mb4_general_ci`.
4. Com o banco selecionado, vá em **Importar** e escolha o arquivo `sql/curso_tele.sql`.
5. Se o seu MySQL tiver outro usuário ou senha, ajuste o `config.php`.
6. Acesse <http://localhost/telecurso>.

### Primeiro acesso

| Usuário | Senha |
| --- | --- |
| `adm_teste` | `123` |

O site pede uma senha nova logo no primeiro login. Essa conta é de administrador: troque a senha antes de liberar o site para outras pessoas.

### O que vem no banco

O arquivo SQL cria os três módulos (Informática Básica, Microsoft Word e Microsoft Excel) e duas aulas de exemplo. As imagens dessas aulas não fazem parte do repositório, por isso aparecem quebradas em uma instalação nova. As outras aulas e as perguntas do quiz são cadastradas em **Conteúdo**, no menu do administrador.

Para levar um site já em uso para outro computador, copie também:

- o banco de dados, exportado pelo phpMyAdmin
- a pasta `uploads`, com as imagens e os vídeos
- a pasta `certificados`, com os PDFs já emitidos

O banco e os certificados têm dados pessoais dos alunos. Não envie esses arquivos para o GitHub.

## Estrutura

| Caminho | O que é |
| --- | --- |
| `index.php` | Página inicial e login |
| `dashboard.php` | Painel do aluno |
| `curso.php`, `quiz.php` | Aula e quiz |
| `admin.php` | Gestão dos alunos |
| `admin_cursos.php` | Gestão de módulos, aulas e perguntas |
| `admin_quiz.php` | Painel de desempenho dos alunos nos quizzes |
| `certificado.php` | Geração do certificado em PDF |
| `cursos.php` | Consulta dos cursos e regras de progresso e bloqueio |
| `menu.php` | Menu das telas internas |
| `config.php` | Conexão com o banco |
| `css/app.css`, `js/app.js` | Estilos e scripts comuns |
| `sql/curso_tele.sql` | Arquivo mestre do banco — importe no phpMyAdmin para criar tudo |

O `sql/curso_tele.sql` é um **único arquivo**: cria todas as tabelas, já traz o conteúdo dos cursos e um administrador inicial (`adm_teste` / `123`). Importe-o apenas em um banco **vazio** — num banco que já tem dados, ele apaga e recria tudo.

## Próximos passos

- [x] Cadastro, login e gestão de alunos
- [x] Progresso do curso
- [x] Emissão de certificado
- [x] Painel para montar e organizar aulas
- [x] Exclusão automática de usuários inativos há mais de 30 dias

## Autor

Feito por [AugustoZx](https://github.com/AugustoZx).
