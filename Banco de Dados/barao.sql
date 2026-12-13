-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 11/12/2026 às 19:27
-- Versão do servidor: 8.4.7
-- Versão do PHP: 8.3.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `barao`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `aluno`
--

DROP TABLE IF EXISTS `aluno`;
CREATE TABLE IF NOT EXISTS `aluno` (
  `matricula` int UNSIGNED NOT NULL,
  `idturma` int UNSIGNED NOT NULL,
  `nome` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ativo` tinyint(1) NOT NULL,
  PRIMARY KEY (`matricula`),
  KEY `idturma` (`idturma`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `avaliacoes`
--

DROP TABLE IF EXISTS `avaliacoes`;
CREATE TABLE IF NOT EXISTS `avaliacoes` (
  `idavaliacoes` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `iddiario` int UNSIGNED NOT NULL,
  `matricula` int UNSIGNED NOT NULL,
  `simulado` float DEFAULT NULL,
  `recuperacao` float DEFAULT NULL,
  `flexivel1` float DEFAULT NULL,
  `flexivel2` float DEFAULT NULL,
  `flexivel3` float DEFAULT NULL,
  `flexivel4` float DEFAULT NULL,
  `flexivel5` float DEFAULT NULL,
  `observacao` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`idavaliacoes`),
  KEY `matricula` (`matricula`),
  KEY `iddiario` (`iddiario`)
) ENGINE=MyISAM AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `diario`
--

DROP TABLE IF EXISTS `diario`;
CREATE TABLE IF NOT EXISTS `diario` (
  `iddiario` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `iddisciplina` int UNSIGNED NOT NULL,
  `idturma` int UNSIGNED NOT NULL,
  `cpf` char(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `unidade` int UNSIGNED NOT NULL,
  PRIMARY KEY (`iddiario`),
  KEY `cpf` (`cpf`),
  KEY `idturma` (`idturma`),
  KEY `iddisciplina` (`iddisciplina`)
) ENGINE=MyISAM AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `disciplina`
--

DROP TABLE IF EXISTS `disciplina`;
CREATE TABLE IF NOT EXISTS `disciplina` (
  `iddisciplina` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `area` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`iddisciplina`)
) ENGINE=MyISAM AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `disciplina`
--

INSERT INTO `disciplina` (`iddisciplina`, `nome`, `area`) VALUES
(1, 'Língua Portuguesa', 'Linguagens'),
(2, 'Literatura', 'Linguagens'),
(3, 'Arte', 'Linguagens'),
(4, 'Educação Física', 'Linguagens'),
(5, 'Língua Inglesa', 'Linguagens'),
(6, 'Matemática', 'Exatas'),
(7, 'Biologia', 'Natureza'),
(8, 'Física', 'Natureza'),
(9, 'Química', 'Natureza'),
(10, 'História', 'Humanas'),
(11, 'Geografia', 'Humanas'),
(12, 'Filosofia', 'Humanas'),
(13, 'Sociologia', 'Humanas');

-- --------------------------------------------------------

--
-- Estrutura para tabela `professor`
--

DROP TABLE IF EXISTS `professor`;
CREATE TABLE IF NOT EXISTS `professor` (
  `cpf` char(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nome` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `senha` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `coordenador` tinyint(1) NOT NULL,
  `administrador` tinyint(1) NOT NULL,
  `area` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`cpf`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `professor`
--


-- --------------------------------------------------------

--
-- Estrutura para tabela `serie`
--

DROP TABLE IF EXISTS `serie`;
CREATE TABLE IF NOT EXISTS `serie` (
  `idserie` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `descricao` char(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`idserie`)
) ENGINE=MyISAM AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `serie`
--

INSERT INTO `serie` (`idserie`, `descricao`) VALUES
(1, '1°'),
(2, '2°'),
(3, '3°');

-- --------------------------------------------------------

--
-- Estrutura para tabela `serie_disciplina`
--

DROP TABLE IF EXISTS `serie_disciplina`;
CREATE TABLE IF NOT EXISTS `serie_disciplina` (
  `idserie` int UNSIGNED NOT NULL,
  `iddisciplina` int UNSIGNED NOT NULL,
  PRIMARY KEY (`idserie`,`iddisciplina`),
  KEY `iddisciplina` (`iddisciplina`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `serie_disciplina`
--

INSERT INTO `serie_disciplina` (`idserie`, `iddisciplina`) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(1, 8),
(1, 9),
(1, 10),
(1, 11),
(1, 12),
(1, 13),
(2, 1),
(2, 2),
(2, 3),
(2, 4),
(2, 5),
(2, 6),
(2, 7),
(2, 8),
(2, 9),
(2, 10),
(2, 11),
(2, 12),
(2, 13),
(3, 1),
(3, 2),
(3, 3),
(3, 4),
(3, 5),
(3, 6),
(3, 7),
(3, 8),
(3, 9),
(3, 10),
(3, 11),
(3, 12),
(3, 13);

-- --------------------------------------------------------

--
-- Estrutura para tabela `turma`
--

DROP TABLE IF EXISTS `turma`;
CREATE TABLE IF NOT EXISTS `turma` (
  `idturma` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `idserie` int UNSIGNED NOT NULL,
  `descricao` char(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ano` int UNSIGNED NOT NULL,
  PRIMARY KEY (`idturma`),
  KEY `Turma_FKIndex1` (`idserie`)
) ENGINE=MyISAM AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
