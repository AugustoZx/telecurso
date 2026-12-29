-- ============================================================
-- Migração: guarda cada RESPOSTA de quiz (para o painel de
-- desempenho do admin: acertos/erros por pergunta e por aluno).
-- Rode UMA vez no phpMyAdmin da hospedagem, no banco do site.
-- ============================================================
CREATE TABLE IF NOT EXISTS `quiz_respostas` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `resultado_id` INT(11) NOT NULL,
  `pergunta_id` INT(11) NOT NULL,
  `opcao_marcada` INT(11) DEFAULT NULL,
  `correta` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_resultado` (`resultado_id`),
  KEY `idx_pergunta` (`pergunta_id`),
  CONSTRAINT `fk_resp_resultado` FOREIGN KEY (`resultado_id`) REFERENCES `quiz_resultados` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_resp_pergunta`  FOREIGN KEY (`pergunta_id`)  REFERENCES `quiz_perguntas`  (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
