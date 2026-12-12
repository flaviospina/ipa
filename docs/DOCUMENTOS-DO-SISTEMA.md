# Documentos utilizados no sistema IPA e onde está cada informação

Situação em 12/12/2026, branch `homologacao`.

Este relatório responde a duas perguntas: **quais documentos alimentam o sistema** e **em que arquivo ou tabela a informação de cada um está guardada**. Os caminhos são relativos à pasta do sistema no servidor.

## 1. Resumo

| Nº | Documento | Situação | Onde a informação está |
|---|---|---|---|
| 1 | Base metodológica da Abordagem ACP (Fases 1 a 8) | Em uso, exceto as 36 palavras antigas, substituídas em 12/dez/26 | `webapp/js/data.js` |
| 2 | Ajustes do relatório individual (Zuvela, 28/set/26) | Em uso | `webapp/js/engine.js` |
| 3 | Relatório geral da equipe — "Minhas contribuições" (Zuvela, 08/nov/26) | Em uso | `admin/index.html` |
| 4 | Revisões Finais dos 4 estilos (referência da IA) | Em uso | `api/referencia/01` a `04` |
| 5 | Mudança comportamental (referência da IA) | Em uso | `api/referencia/05` |
| 6 | Sínteses descritivas dos 4 estilos (23/mar/26, pasta do Drive) | Em uso | `webapp/js/engine.js` |
| 7 | Textos padronizados do Relatório Resumido (28/nov/26) | Em uso | `webapp/js/engine.js` |
| 8 | Modelos de layout do Relatório Resumido (imagens de nov/26) | Em uso | `webapp/js/engine.js` e `webapp/css/app.css` |
| 9 | Regras editoriais para a IA (tom condicional; positivo antes do negativo) | Em uso | `api/lib-ia.php` |
| 10 | Revisões Integrais dos 4 estilos — segmento B2B (08 e 09/dez/26) | **Em uso em parte**: só os textos de cada palavra | `webapp/js/data.js` e `api/significados.php` |
| 11 | Sínteses dos estilos revisadas — B2B (09/dez/26) | **Recebido, ainda não aplicado** | — |
| 12 | Palavras do segmento B2B — núcleo duro e núcleo específico (07/dez/26) | Em uso desde 12/dez/26 | `webapp/js/data.js` e `api/api.php` |

Dos documentos B2B (10 a 12) já estão aplicados: as 36 palavras, os textos de cada palavra, o nome do quarto estilo ("Estilo Centrado no Equilíbrio Dinâmico") e o nome do instrumento (hoje "Indicador do Perfil de Atendimento", conforme o material da marca ACPE de 12/dez/2026). A nova síntese e as novas descrições gerais dos estilos ainda não.

## 2. Documentos em uso

### 2.1 Base metodológica da Abordagem ACP (Fases 1 a 8)

É a origem de quase todo o texto fixo do IPA. Tudo está em **`webapp/js/data.js`**. Desde 12/dez/26, os blocos ligados às palavras (`ACP.QUADROS`, `ACP.DETALHE`, `ACP.FRASE` e `ACP.ACAO`) vêm dos documentos B2B, descritos na seção 2.9.

| Conteúdo | Bloco no arquivo |
|---|---|
| Os 4 estilos, cores e a necessidade do cliente que cada um atende | `ACP.STYLES` |
| As 36 palavras do formulário (12 por momento), com estilo, núcleo (duro ou específico), significado e risco | `ACP.QUADROS` |
| Textos de apresentação e objetivos do relatório | `ACP.FASE1`, `ACP.FASE2` |
| Descrição de cada estilo, quando funciona bem, pontos de vigilância e autopoliciamento | `ACP.PERFIS` |
| Regra dos 15 pontos e as quatro classificações de flexibilidade | `ACP.CRITERIOS` |
| Texto-síntese das recomendações | `ACP.FASE7` |
| O que significa a pontuação baixa e a alta de cada palavra | `ACP.DETALHE` |
| Frase comportamental que substitui a palavra no relatório | `ACP.FRASE` |
| Ação "como modular" e "como fortalecer" de cada palavra (72 ações) | `ACP.ACAO` |

Cópias derivadas, que precisam mudar junto quando as palavras mudarem:

- `api/api.php`, constante `EXPECTED`: lista dos códigos das 36 palavras que o servidor aceita.
- `api/significados.php`: significado de cada palavra, enviado à IA.

### 2.2 Ajustes do relatório individual (Zuvela, 28/set/26)

Definiu a frase do Campo de Forças de Lewin ("moderá-la e valorizar, ao mesmo tempo, as forças de…") e os quadros por momento na seção de talentos e pontos a desenvolver. Está em **`webapp/js/engine.js`**, função `Engine.renderRelatorio`.

### 2.3 Relatório geral da equipe — "Minhas contribuições" (Zuvela, 08/nov/26)

Definiu a estrutura da Visão Coletiva: distribuição dos estilos, médias em ordem decrescente, cada pessoa em relação à média, flexibilidade, leitura por momento, resumo descritivo, destaque e recomendações comuns. Está em **`admin/index.html`**, função `renderEstudo`.

### 2.4 Revisões Finais dos 4 estilos e mudança comportamental (referência da IA)

São os textos que a IA consulta para escrever a análise personalizada. Ficam em **`api/referencia/`**, pasta bloqueada para acesso direto pela internet:

| Arquivo | Conteúdo |
|---|---|
| `00-sintese-metodologia.md` | Síntese operacional da metodologia (resumo redigido para a IA a partir dos documentos abaixo) |
| `01-estilo-atencao.md` | Revisão Final — Estilo Centrado na Atenção |
| `02-estilo-comunicacao.md` | Revisão Final — Estilo Centrado na Comunicação |
| `03-estilo-procedimento.md` | Revisão Final — Estilo Centrado no Procedimento |
| `04-estilo-equilibrado.md` | Revisão Final — Estilo Equilibrado |
| `05-mudanca-comportamental.md` | Mudança comportamental (versão sem os trechos internos de negociação e preços) |

A cada análise, a IA recebe a síntese, a Revisão Final **apenas do estilo predominante** da pessoa e o texto de mudança comportamental. A montagem desse envio está em `api/lib-ia.php`.

### 2.5 Sínteses descritivas dos 4 estilos (23/mar/26, pasta do Drive)

Quatro documentos (`SínteseDescriEstiloAtenção`, `…Comunicação`, `…Procedimento` e `…Equilibrado`, todos de 23/mar/26). Formam o **anexo de consulta** no fim do Relatório Completo. Estão em **`webapp/js/engine.js`**, bloco `SINTESES_ESTILOS`.

### 2.6 Textos padronizados do Relatório Resumido (28/nov/26)

Definição de cada estilo (ao lado do cartão do estilo predominante) e texto complementar (depois da tabela de pontuação e do gráfico de rosca). Estão em **`webapp/js/engine.js`**, bloco `RESUMO_ESTILOS`. A leitura do percurso nos momentos ("O ponto mais alto de todo o percurso é…") é calculada com os pontos da pessoa pela função `leituraPercurso`, no mesmo arquivo.

### 2.7 Modelos de layout do Relatório Resumido (imagens de nov/26)

A disposição dos blocos do resumido segue as imagens enviadas. Está em **`webapp/js/engine.js`** (função `Engine.renderResumo`) e em **`webapp/css/app.css`** (classes que começam com `rz-`).

### 2.8 Regras editoriais para a IA

Tom condicional ("pode ser que você…"), o positivo sempre antes do negativo, sem citar as palavras do formulário e sem a IA calcular números. Estão no texto de instrução enviado à IA, em **`api/lib-ia.php`**, função `prompt_ia`.

### 2.9 Palavras do segmento B2B e Revisões Integrais (dez/26)

O documento das palavras (07/dez/26) define a matriz em uso: 12 palavras do Núcleo Duro (a primeira de cada estilo em cada momento) e 24 do Núcleo Específico de Vendas Consultivas B2B. As Revisões Integrais dos quatro estilos (08 e 09/dez/26) trazem, para cada palavra, o significado, o padrão adequado, o uso excessivo e o baixo uso.

| Conteúdo | Origem no documento | Onde está |
|---|---|---|
| As 36 palavras, por momento e estilo | Documento das palavras | `webapp/js/data.js`, `ACP.QUADROS` |
| Lista de códigos que o servidor aceita | Documento das palavras | `api/api.php`, constante `EXPECTED` |
| Descrição comportamental de cada palavra | "Conceituação e significado" | `ACP.QUADROS` (campo `sig`) e `api/significados.php` |
| O que significa a pontuação baixa | "Baixo uso (falta)" | `ACP.DETALHE` (campo `baixo`) e `ACP.QUADROS` (campo `risco`) |
| O que significa a pontuação alta | "Uso excessivo (exagero)" | `ACP.DETALHE` (campo `alto`) |
| Frase curta usada no relatório no lugar da palavra | "Padrão adequado" | `ACP.FRASE` |
| Ações "como modular" e "como fortalecer" (72) | **Não constam dos documentos**: foram redigidas a partir do "padrão adequado" e do "uso excessivo" e aguardam a revisão do Zuvela | `ACP.ACAO` |

Os diagnósticos respondidos antes da troca continuam no banco com os códigos das palavras antigas. As pontuações gravadas seguem valendo nos indicadores; só não é possível gerar a análise da IA para eles.

## 3. Documentos recebidos e ainda não aplicados (segmento B2B)

| Documento | O que falta aplicar | Onde entrará |
|---|---|---|
| Revisões Integrais dos 4 estilos B2B (08 e 09/dez/26) | Descrição geral de cada estilo, aspectos positivos e negativos | `webapp/js/data.js` (`ACP.PERFIS`) |
| Revisões Integrais dos 4 estilos B2B (08 e 09/dez/26) | Substituir os textos que a IA consulta | `api/referencia/01` a `04` |
| Sínteses revisadas B2B (09/dez/26) | Anexo do Relatório Completo e textos do Relatório Resumido | `webapp/js/engine.js` (`SINTESES_ESTILOS` e `RESUMO_ESTILOS`) |

Estão em espera por decisão do Flávio, até a conversa com o Zuvela. Outros pontos em aberto: nomes das classificações de flexibilidade e subtítulos B2B dos momentos (os três documentos trazem redações diferentes).

## 4. Onde ficam os dados gerados pelo uso

### 4.1 Banco de dados (MySQL)

| Tabela | O que guarda |
|---|---|
| `ipa_respostas` | Cada diagnóstico: identificação, empresa, as 36 notas, pontuação por estilo, estilo predominante, classificação, o relatório completo em HTML, o texto da IA e a data de envio do relatório por e-mail |
| `ipa_respostas_palavras` | As 36 notas de cada diagnóstico, uma linha por palavra |
| `ipa_360` e `ipa_360_palavras` | Avaliações 360° (anônimas) e as notas de cada uma; também aceitam exclusão reversível |
| `ipa_empresas` | Empresas, código do link, segmento e forma de entrega do relatório completo |
| `ipa_gestores` | Responsáveis de cada empresa (login da Área da Empresa) |
| `ipa_admins` | Contas de administrador |
| `ipa_login_log` | Tentativas de login, usadas no bloqueio por excesso de erros |
| `ipa_funcionarios` | Funcionários cadastrados pela empresa: segmento, função (da lista do segmento), cargo (digitado), área e o código do link pessoal |
| `ipa_segmentos` e `ipa_segmento_funcoes` | Segmentos e as funções de cada um, definidos pelo administrador |
| `ipa_config` | Configurações gerais, como o tempo de espera para um novo preenchimento e quantas palavras por estilo são do Núcleo Duro (`palavras_nd`) |
| `ipa_atividades` | Registro de atividades: quem fez o quê e quando (entradas, cadastros, alterações, exclusões, convites e envios). Somente leitura |
| `ipa_palavras` | Palavras do instrumento: Núcleo Duro (comum a todos os segmentos) e Núcleo Específico (conjunto padrão e conjuntos por segmento), com os textos de cada palavra. Palavras substituídas ficam guardadas para o histórico |
| `ipa_conteudos` | Versões dos documentos de referência da IA e dos textos fixos do relatório alterados na Administração (aba "Textos e documentos"). Só uma versão fica em uso por item; sem versão em uso, vale o original do sistema |

As senhas são guardadas somente como código criptográfico (hash), nunca em texto. Itens excluídos pelo administrador não são apagados: recebem uma marca (`excluido_em`) e deixam de aparecer nas telas e de entrar nos cálculos.

### 4.2 Arquivos no servidor

| Local | O que guarda |
|---|---|
| `api/arquivos/empresa-N/` | Cópia em HTML de cada relatório completo, separada por empresa (os sem empresa vão para `api/arquivos/avulsos/`); acesso direto bloqueado |
| `marca/` | Logos, ícones, imagens de compartilhamento e fonte das capas da marca ACPE, usados por todas as páginas, pelos e-mails e pelas capas dos PDFs |
| `api/config.php` | Dados de acesso ao banco, chaves do administrador e do painel, chave da IA e endereço do n8n. Não vai para o repositório |

### 4.3 Navegador do respondente

O progresso do preenchimento e a fila de reenvio ficam guardados no navegador de quem responde, até o envio ser confirmado pelo servidor.

### 4.4 Serviços externos

| Serviço | O que recebe |
|---|---|
| Google Gemini (IA) | Nome, função, organização, pontuações e a descrição dos comportamentos mais e menos valorizados. Devolve os textos da análise |
| n8n (e-mails) | Nome, e-mail, área, segmento, link e o texto do e-mail de convite ou de relatório |

## 5. Estrutura de arquivos do sistema

| Pasta | Função |
|---|---|
| `webapp/` | Formulário do IPA, formulário 360° e geração dos relatórios |
| `empresa/` | Área da Empresa: indicadores, relatórios, funcionários e convites |
| `admin/` | Administração: empresas, responsáveis, relatórios, segmentos, configurações e administradores |
| `painel/` | Painel do consultor |
| `api/` | Servidor: gravação e leitura dos dados, IA, e-mails e migrações do banco |
| `home/` e `tutorial/` | Página inicial e tutoriais |
