-- =====================================================================
-- Migração do sistema de login - CEBM
-- Execute UMA vez no phpMyAdmin (aba SQL) ANTES de usar o novo login.
-- =====================================================================

-- 1) Senha precisa caber um hash (bcrypt gera 60 caracteres)
ALTER TABLE Professor MODIFY senha VARCHAR(255) NOT NULL;

-- 2) Área do coordenador (Exatas, Humanas, Linguagens, Natureza...)
ALTER TABLE Professor ADD COLUMN area VARCHAR(50) NULL AFTER administrador;

-- 3) Área de cada disciplina (é o que liga o coordenador aos diários dele)
ALTER TABLE disciplina ADD COLUMN area VARCHAR(50) NULL;

-- 4) Preencha a área das disciplinas. Exemplos:
-- UPDATE disciplina SET area = 'Exatas'   WHERE nome IN ('Matemática', 'Física', 'Química');
-- UPDATE disciplina SET area = 'Humanas'  WHERE nome IN ('História', 'Geografia', 'Filosofia', 'Sociologia');
-- UPDATE disciplina SET area = 'Linguagens' WHERE nome IN ('Português', 'Inglês', 'Artes');

-- 5) Defina a área de cada coordenador. Exemplo:
-- UPDATE Professor SET area = 'Exatas' WHERE cpf = '00000000000';

-- 6) Garanta que existe ao menos um administrador. Exemplo:
-- UPDATE Professor SET administrador = 1 WHERE cpf = '00000000000';

-- Observação: as senhas já cadastradas continuam funcionando. Cada uma é
-- convertida automaticamente para hash no primeiro login bem-sucedido.
