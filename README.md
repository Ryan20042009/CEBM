
# CEBM

### Sistema Integrado de Gestão Acadêmica

![PHP](https://img.shields.io/badge/PHP-8.1-777BB4)
![MySQL](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1)
![JavaScript](https://img.shields.io/badge/JavaScript-ES-F7DF1E)
![Interface](https://img.shields.io/badge/Interface-Web-2563EB)

> Conectando educação, tecnologia e resultados.

## Sobre o projeto

O **CEBM**, é uma plataforma web de gestão acadêmica desenvolvida para centralizar e simplificar a rotina de professores e administradores escolares. Seu objetivo é reduzir tarefas manuais, organizar informações acadêmicas e facilitar o acompanhamento do desempenho dos estudantes.

## Funcionalidades

- Autenticação e controle de acesso de administradores e professores.
- Gerenciamento de alunos, professores e turmas.
- Criação, edição e exclusão de diários de classe por unidade (1 a 4).
- Criação de diários em lote e exclusão geral com confirmação e senha administrativa.
- Registro de avaliações e notas.
- Importação de alunos por arquivos XLSX, CSV ou TXT e modelo de planilha Excel.
- Consulta de desempenho acadêmico e gráficos.
- Emissão de relatórios e boletins em PDF.
- Visualização de boletins na própria página com PDF.js.

## Tecnologias

| Tecnologia | Finalidade |
| --- | --- |
| PHP 8.1 | Lógica do servidor (versão-alvo de compatibilidade) |
| MySQL / MariaDB | Armazenamento de dados |
| PDO | Conexão com o banco de dados |
| HTML, CSS e JavaScript | Interface e interações |
| FPDF | Geração de documentos PDF |
| Mozilla PDF.js 5.6.205 | Visualização de boletins PDF |

## Estrutura do projeto

```text
CEBM/
├── app/                 # Autenticação, consultas e componentes
├── assets/
│   ├── css/             # Estilos
│   ├── js/              # Scripts
│   ├── img/             # Imagens
│   ├── modelos/         # Modelo de importação Excel
│   └── pdfjs/           # Visualizador PDF
├── config/
│   └── conexao.php      # Conexão com o banco
├── database/
│   ├── exemplos/        # Exemplo de importação
│   └── migracao_login.sql
├── vendor/fpdf/         # Biblioteca FPDF
├── index.php
├── login.php
├── diario.php
├── avaliacao.php
├── boletim.php
├── graficos.php
└── README.md
```

## Requisitos

- Servidor web com PHP e MySQL ou MariaDB.
- Extensão PDO MySQL.
- ZIP, XMLReader e SimpleXML para importação XLSX.
- iconv ou mbstring para geração de PDF.
- Banco de dados original do sistema, fornecido separadamente.


## Importação de alunos

Utilize o modelo disponível na tela de importação ou em `assets/modelos/modelo-importacao-alunos.xlsx`.

| Coluna A | Coluna B |
| --- | --- |
| Matrícula | Nome do aluno |
| 20260001 | Aluno Exemplo |

## Solução de problemas

| Erro | Verificação recomendada |
| --- | --- |
| 404 | Confira o diretório público, a URL e a presença de `index.php`. |
| PDOException 1044 | Confira o nome do banco e as permissões do usuário MySQL. |
| Falha ao importar XLSX | Confira ZIP, XMLReader e SimpleXML. |
| Tabela não encontrada | Confira a importação do banco e os nomes em minúsculas. |

## Segurança e manutenção

- Não publique credenciais reais nem dados de alunos em repositórios públicos.
- Restrinja o acesso HTTP direto a `app/`, `config/`, `database/` e `vendor/`.
- Utilize HTTPS e mantenha backups periódicos.
- No Apache, permita a aplicação das regras `.htaccess`; em outros servidores, configure proteções equivalentes.
- Revise permissões e teste as operações administrativas antes de disponibilizar o sistema.

## Licença

A licença do código próprio do projeto ainda não foi definida. As bibliotecas de terceiros possuem suas respectivas licenças, distribuídas junto ao projeto.

---

**CEBM — Conectando educação, tecnologia e resultados.**
