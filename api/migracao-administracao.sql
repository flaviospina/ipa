-- ============================================================
-- IPA — MIGRAÇÃO "CONTROLES DA ADMINISTRAÇÃO"
--
-- Importe este arquivo no phpMyAdmin (aba "Importar") no banco
-- da HOMOLOGAÇÃO. Pode ser importado mais de uma vez sem risco:
-- só cria o que ainda não existe e não altera nem apaga dados.
--
-- O que ele cria:
--   • ipa_atividades — registro de atividades: quem fez o quê e
--     quando (entradas, cadastros, alterações, exclusões,
--     restaurações, convites e envios). Só leitura pelo sistema.
--   • ipa_palavras — as palavras do instrumento (Núcleo Duro e
--     Núcleo Específico por segmento), com os textos que
--     alimentam os relatórios. Já vem com as 36 palavras atuais.
--   • palavras_nd em ipa_config — quantas palavras do Núcleo
--     Duro por estilo em cada momento (padrão: 1).
--   • ipa_conteudos — versões dos documentos de referência da IA
--     e dos textos fixos do relatório alterados na Administração.
--     Começa vazia: enquanto nada for publicado, valem os
--     documentos e os textos originais do sistema.
--
-- Se você importou este arquivo antes de 13/dez/2026 (quando
-- ainda não havia as palavras ou os textos e documentos),
-- importe de novo: só o que falta será acrescentado.
--
-- Ao final aparece uma conferência: todos os itens devem estar "ok".
-- ============================================================

CREATE TABLE IF NOT EXISTS ipa_atividades (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    criado_em    DATETIME      NOT NULL,                 -- data e hora em UTC
    ator_tipo    VARCHAR(12)   NOT NULL,                 -- admin | gestor | visitante
    ator_id      INT           NOT NULL DEFAULT 0,       -- 0 = chave mestra / não identificado
    ator_nome    VARCHAR(190)  NOT NULL DEFAULT '',
    empresa_id   INT           NULL,                     -- empresa a que a ação se refere
    empresa_nome VARCHAR(190)  NOT NULL DEFAULT '',
    categoria    VARCHAR(40)   NOT NULL,
    acao         VARCHAR(190)  NOT NULL,                 -- o que foi feito
    alvo         VARCHAR(250)  NOT NULL DEFAULT '',      -- sobre qual item
    detalhe      VARCHAR(1000) NOT NULL DEFAULT '',      -- o que mudou (antes → depois)
    ip           VARCHAR(45)   NOT NULL DEFAULT '',
    KEY idx_ativ_data (criado_em),
    KEY idx_ativ_empresa (empresa_id),
    KEY idx_ativ_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações gerais (a mesma tabela da migracao-segmentos.sql; criada aqui
-- também para este arquivo não depender da ordem de importação).
CREATE TABLE IF NOT EXISTS ipa_config (
    chave VARCHAR(60)  NOT NULL PRIMARY KEY,
    valor VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- palavras_nd = quantas palavras do Núcleo Duro em cada estilo de cada momento
-- (0 a 3). O total é sempre 3 por estilo em cada momento: 36 palavras.
INSERT IGNORE INTO ipa_config (chave, valor) VALUES ('palavras_nd', '1');

-- PALAVRAS DO INSTRUMENTO
--   grupo        ND = Núcleo Duro (comum a todos os segmentos)
--                NE = Núcleo Específico
--   segmento_id  0  = Núcleo Duro, ou Núcleo Específico do CONJUNTO PADRÃO
--                     (Vendas Consultivas B2B), usado pelos segmentos que
--                     ainda não têm palavras próprias
--                >0 = Núcleo Específico daquele segmento
--   quadro       1 = início, 2 = durante, 3 = término do atendimento
--   estilo       A = Atenção, C = Comunicação, P = Procedimento, E = Equilíbrio Dinâmico
--   ordem        posição (1 a 3) dentro do estilo, no grupo
--   codigo       identificador gravado nas respostas; nunca muda
--   excluido_em  palavra substituída ou retirada: sai do questionário, mas
--                continua aqui para o histórico das respostas já dadas
CREATE TABLE IF NOT EXISTS ipa_palavras (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME     NULL,
    codigo        VARCHAR(60)  NOT NULL,
    grupo         CHAR(2)      NOT NULL,
    segmento_id   INT          NOT NULL DEFAULT 0,
    quadro        TINYINT      NOT NULL,
    estilo        CHAR(1)      NOT NULL,
    ordem         TINYINT      NOT NULL,
    palavra       VARCHAR(60)  NOT NULL,
    significado   VARCHAR(600) NOT NULL DEFAULT '',   -- o que a palavra significa (também alimenta a IA)
    risco         VARCHAR(600) NOT NULL DEFAULT '',   -- o que a falta dela provoca no cliente
    uso_baixo     VARCHAR(600) NOT NULL DEFAULT '',   -- leitura da pontuação baixa
    uso_alto      VARCHAR(600) NOT NULL DEFAULT '',   -- leitura da valorização excessiva
    frase         VARCHAR(120) NOT NULL DEFAULT '',   -- frase curta que substitui a palavra no relatório
    moderar       VARCHAR(600) NOT NULL DEFAULT '',   -- como modular
    fortalecer    VARCHAR(600) NOT NULL DEFAULT '',   -- como fortalecer
    excluido_em   DATETIME     NULL,
    UNIQUE KEY uq_palavra_codigo (codigo),
    KEY idx_palavra_posicao (grupo, segmento_id, quadro, estilo, ordem)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- As 36 palavras atuais (matriz Vendas Consultivas B2B, dez/2026): 12 do
-- Núcleo Duro e 24 do Núcleo Específico do conjunto padrão. INSERT IGNORE:
-- importar de novo não duplica nem desfaz o que já foi alterado pela tela.
INSERT IGNORE INTO ipa_palavras
  (codigo, grupo, segmento_id, quadro, estilo, ordem, palavra,
   significado, risco, uso_baixo, uso_alto, frase, moderar, fortalecer)
VALUES
  ('Q1_RECEPTIVO', 'ND', 0, 1, 'A', 1, 'RECEPTIVO',
   'Prontidão e abertura para receber o cliente e as suas demandas logo no primeiro contato, com postura aberta e escuta sem interrupções.',
   'Frieza na postura, olhar preso a telas ou anotações e sinais de impaciência no primeiro contato fecham a porta da relação antes de ela começar.',
   'o primeiro contato pode ser percebido como frio: postura fechada, olhar voltado para telas ou anotações e sinais de impaciência ao receber o cliente.',
   'a receptividade em excesso pode virar informalidade ou efusividade invasiva, antes mesmo de você entender a cultura da empresa cliente.',
   'Recebe o cliente com abertura e disponibilidade',
   'Antes de se soltar, observe o grau de formalidade do interlocutor e da empresa: comece sóbrio e ajuste o tom ao que ele demonstrar.',
   'Nos primeiros minutos, afaste telas e anotações, mantenha o olhar no cliente e deixe que ele exponha o motivo da reunião sem interrompê-lo.'),
  ('Q1_ACOLHEDOR', 'NE', 0, 1, 'A', 1, 'ACOLHEDOR',
   'Capacidade de transmitir conforto e segurança emocional desde a recepção, com calor humano e tom de voz tranquilizador.',
   'Um atendimento distante, de tom burocrático e insensível ao estresse do cliente faz com que ele se sinta tratado como um mero contrato.',
   'o atendimento pode soar distante e burocrático, pouco sensível ao estresse ou ao momento vivido pelo cliente.',
   'o acolhimento em excesso pode virar paternalismo ou solicitude sufocante, que infantiliza o interlocutor.',
   'Acolhe com calor humano e tom tranquilizador',
   'Acolha e devolva o protagonismo: depois da recepção, pergunte ao cliente como ele prefere conduzir a conversa, em vez de decidir por ele.',
   'Crie um ritual mínimo de recepção: cumprimente pelo nome, ajuste o tom de voz e reconheça o momento do cliente antes de entrar na pauta.'),
  ('Q1_PROXIMO', 'NE', 0, 1, 'A', 2, 'PRÓXIMO',
   'Capacidade de encurtar o distanciamento corporativo e mostrar-se acessível, adaptando a linguagem ao contexto do cliente.',
   'Uma postura fria, cerimoniosa demais ou desinteressada da realidade do cliente mantém a relação no plano puramente transacional.',
   'a postura pode ser lida como distante, cerimoniosa demais ou desinteressada da realidade do cliente.',
   'a proximidade em excesso pode levar à quebra inadequada de hierarquia ou à invasão da privacidade do cliente.',
   'Mostra-se acessível e próximo do cliente',
   'Deixe que o cliente defina o grau de proximidade: evite perguntas pessoais e intimidade antes de ele dar abertura.',
   'Use a linguagem e os exemplos do próprio cliente e mostre envolvimento pessoal com a busca da solução para a equipe dele.'),
  ('Q1_CLARO', 'ND', 0, 1, 'C', 1, 'CLARO',
   'Transmite mensagens diretas e sem ambiguidade na abordagem inicial, com linguagem simples e ritmo adequado.',
   'Uma comunicação confusa, cheia de siglas internas e falas pouco audíveis, deixa o cliente desorientado logo no início.',
   'a abordagem inicial pode sair confusa, com siglas internas e jargões que deixam o cliente desorientado.',
   'a clareza em excesso pode virar simplificação redundante, que explica o óbvio e subestima o interlocutor.',
   'Explica o objetivo do encontro com clareza',
   'Pergunte o que o cliente já conhece antes de explicar: assim você evita repetir o óbvio.',
   'Abra a reunião dizendo, em uma frase e sem siglas, qual é o objetivo do encontro, e confirme se ficou claro.'),
  ('Q1_CONCISO', 'NE', 0, 1, 'C', 1, 'CONCISO',
   'Expressa o essencial com poucas palavras, indo direto ao ponto e valorizando o tempo do interlocutor.',
   'A prolixidade na abertura consome o tempo da reunião com informações que não interessam ao cliente.',
   'a abertura pode se alongar em informações pouco relevantes, tomando o tempo do cliente.',
   'a concisão em excesso pode soar apressada ou monossilábica e omitir dados essenciais de contexto.',
   'Vai direto ao ponto na abertura',
   'Depois da síntese, verifique se faltou contexto: pergunte se o cliente quer que você detalhe algum ponto.',
   'Prepare uma fala de abertura de até dois minutos com o escopo e o objetivo, e corte o que não ajuda o cliente a decidir.'),
  ('Q1_ARTICULADO', 'NE', 0, 1, 'C', 2, 'ARTICULADO',
   'Conecta as ideias de forma lógica, fluida e convincente, demonstrando domínio do assunto.',
   'Uma fala hesitante, com vícios de linguagem e ideias desconexas, transmite despreparo.',
   'a fala pode parecer hesitante ou desconexa, com vícios de linguagem que transmitem despreparo.',
   'a articulação em excesso pode soar como oratória professoral ou pomposa, artificial ou intimidadora.',
   'Encadeia as ideias com lógica e fluência',
   'Troque parte do discurso por perguntas: fluência demais pode intimidar, e o diálogo aproxima.',
   'Organize a fala em três blocos (cenário, desafio e solução) e ensaie a passagem de um para o outro antes da reunião.'),
  ('Q1_ORGANIZADO', 'ND', 0, 1, 'P', 1, 'ORGANIZADO',
   'Prepara com método a pauta, os materiais e os dados necessários para iniciar o atendimento com ordem e sequência.',
   'Desorganização visível de materiais ou links, atraso para começar e falta de informações básicas sobre o cliente passam imagem de improviso.',
   'o início pode passar imagem de improviso: materiais ou links desorganizados, atraso para começar e falta de informações básicas sobre o cliente.',
   'a organização em excesso pode virar rigidez cadastral, gastando o início da reunião com formulários antes de ouvir o cliente.',
   'Chega com pauta e materiais em ordem',
   'Deixe formulários e cadastros para depois da escuta inicial: primeiro o cliente, depois o registro.',
   'Antes de cada reunião, confira pauta, materiais e acessos (sala ou link) e tenha à mão os dados básicos do cliente.'),
  ('Q1_PREPARADO', 'NE', 0, 1, 'P', 1, 'PREPARADO',
   'Conhece previamente o histórico do cliente, o setor em que atua e o perfil dos interlocutores antes do primeiro contato.',
   'Chegar à reunião sem conhecer o segmento da empresa ou trocando o nome dos interlocutores compromete a credibilidade desde o início.',
   'você pode chegar ao primeiro contato sem conhecer bem o segmento do cliente ou os interlocutores, o que compromete a credibilidade.',
   'a preparação exibida em excesso pode soar invasiva, como se o cliente tivesse sido investigado antes da conversa.',
   'Estuda o cliente antes do primeiro contato',
   'Use o que estudou para fazer boas perguntas, não para exibir dados: cite apenas o que for útil à conversa.',
   'Reserve alguns minutos antes de cada primeiro contato para levantar o setor, as notícias recentes e o perfil dos interlocutores.'),
  ('Q1_ANALITICO', 'NE', 0, 1, 'P', 2, 'ANALÍTICO',
   'Examina criticamente dados, indicadores e informações do cliente antes de formular hipóteses.',
   'Emitir opiniões precoces sobre a empresa, sem analisar os dados concretos, leva a diagnósticos superficiais.',
   'há risco de superficialidade: opiniões precoces sobre a empresa, antes de analisar os dados concretos.',
   'a análise em excesso pode virar paralisia, com exigência de muitos dados e planilhas antes de iniciar o diálogo.',
   'Analisa os dados antes de opinar',
   'Defina o mínimo de dados necessário para começar e avance com hipóteses declaradas como provisórias.',
   'Antes de opinar, consulte ao menos dois indicadores do cliente e fundamente neles a sua primeira leitura.'),
  ('Q1_PROATIVO', 'ND', 0, 1, 'E', 1, 'PROATIVO',
   'Toma a iniciativa de se conectar com o cliente e de conduzir a abertura, antes que surjam dúvidas ou barreiras.',
   'A passividade, à espera de que o cliente tome a iniciativa, deixa o início do atendimento sem condução.',
   'pode haver passividade na abertura, à espera de que o cliente tome a iniciativa da conversa.',
   'a proatividade em excesso pode virar afobação ou atropelo da fala do cliente, no desejo de conduzir a pauta.',
   'Toma a iniciativa na abertura',
   'Conduza a abertura com perguntas e pausas: dê tempo para o cliente concluir antes de avançar na pauta.',
   'Inicie você a conversa: cumprimente, proponha a pauta e faça a primeira pergunta sobre a necessidade do cliente.'),
  ('Q1_ESTRATEGICO', 'NE', 0, 1, 'E', 1, 'ESTRATÉGICO',
   'Conecta a abordagem inicial aos desafios e aos objetivos de negócio do cliente.',
   'Uma abordagem estritamente transacional, focada apenas em preço ou em pacotes prontos, reduz o valor percebido do atendimento.',
   'a abordagem pode ficar transacional, centrada em preço ou em soluções prontas, sem ligação com os objetivos do cliente.',
   'a visão estratégica em excesso pode virar abstração teórica no primeiro contato, deixando de lado o acolhimento inicial.',
   'Liga a conversa aos objetivos do negócio',
   'Comece pelo acolhimento e pelo caso concreto; traga a visão de longo prazo depois que o cliente se sentir ouvido.',
   'Na abertura, pergunte que resultado de negócio o cliente espera e relacione a sua proposta a esse objetivo.'),
  ('Q1_SINTONIZADO', 'NE', 0, 1, 'E', 2, 'SINTONIZADO',
   'Percebe o clima emocional, a cultura e o perfil do interlocutor e ajusta o tom de voz, o ritmo e a formalidade.',
   'Manter o mesmo tom diante de um interlocutor apressado, tenso ou preocupado mostra desconexão com o momento dele.',
   'pode haver desconexão com o momento do interlocutor, mantendo o mesmo tom diante de alguém apressado, tenso ou preocupado.',
   'a sintonia em excesso pode virar imitação do interlocutor, que soa artificial ou manipuladora.',
   'Ajusta tom e ritmo ao interlocutor',
   'Ajuste o ritmo e o tom, mas preserve o seu jeito: acompanhar o cliente não é imitá-lo.',
   'Nos primeiros instantes, observe se o cliente está apressado, tenso ou receptivo e ajuste o ritmo e a formalidade a isso.'),
  ('Q2_ATENCIOSO', 'ND', 0, 2, 'A', 1, 'ATENCIOSO',
   'Mantém presença e foco contínuos no interlocutor durante o atendimento, acompanhando também os sinais não verbais.',
   'Dispersar-se com celular ou e-mail durante a reunião transmite descaso pelo que o cliente está dizendo.',
   'pode haver dispersão durante a reunião (celular, e-mail), o que o cliente tende a ler como descaso.',
   'a atenção em excesso pode constranger: olhar fixo demais ou interrupções constantes para checar se está tudo bem.',
   'Mantém foco total no interlocutor',
   'Cheque o conforto do cliente em momentos-chave, não a todo instante, e alterne o olhar entre a pessoa e as anotações.',
   'Silencie as notificações na reunião e anote os pontos-chave sem perder o contato visual com quem fala.'),
  ('Q2_EMPATICO', 'NE', 0, 2, 'A', 1, 'EMPÁTICO',
   'Compreende o momento emocional e as pressões vividas pelo interlocutor, validando as suas dificuldades.',
   'Frieza metódica, julgamento precipitado das falhas do cliente e desdém pelas suas angústias afastam o interlocutor.',
   'o diagnóstico pode soar frio e metódico, com julgamento precipitado das dificuldades do cliente.',
   'a empatia em excesso pode levar você a absorver o estresse do cliente e a perder a neutralidade e a objetividade.',
   'Compreende as pressões vividas pelo cliente',
   'Acolha a dificuldade do cliente e volte ao método: reconheça o que ele sente e retome a análise objetiva.',
   'Antes de propor qualquer solução, reconheça em voz alta o desafio que o cliente descreveu.'),
  ('Q2_DEDICADO', 'NE', 0, 2, 'A', 2, 'DEDICADO',
   'Empenha-se em dar o melhor suporte ao cliente, acompanhando com zelo os detalhes da solução.',
   'Atendimento superficial, acompanhamento desleixado das etapas e respostas genéricas mostram que o caso do cliente não é prioridade.',
   'o atendimento pode parecer superficial, com respostas genéricas e pouco acompanhamento das etapas.',
   'a dedicação em excesso pode se prender a detalhes pouco relevantes e atrasar a entrega como um todo.',
   'Acompanha com zelo os detalhes do caso',
   'Separe o que é essencial do que é acabamento: combine o prazo da entrega e não o sacrifique por detalhes.',
   'Em cada etapa, dê ao cliente um retorno específico sobre o caso dele, e não uma resposta padrão.'),
  ('Q2_EXPLICATIVO', 'ND', 0, 2, 'C', 1, 'EXPLICATIVO',
   'Esclarece as razões, os métodos e as etapas durante a execução do serviço, mantendo o cliente orientado.',
   'Executar a parte técnica em silêncio, sem explicar o que está sendo feito, gera tensão e dúvida.',
   'a execução pode ocorrer em silêncio, sem explicar o que está sendo feito, o que gera tensão e dúvida.',
   'a explicação em excesso pode detalhar bastidores do método que não interessam ao cliente e atrasar a reunião.',
   'Explica o porquê de cada etapa',
   'Explique o porquê de cada etapa em uma frase e aprofunde só se o cliente pedir.',
   'Ao iniciar cada etapa, diga o que será feito e para que serve, e pergunte se ficou alguma dúvida.'),
  ('Q2_INVESTIGATIVO', 'NE', 0, 2, 'C', 1, 'INVESTIGATIVO',
   'Faz perguntas que aprofundam o entendimento, para descobrir as causas e as necessidades não ditas.',
   'Aceitar a primeira fala do cliente, sem aprofundar as causas, leva a uma investigação superficial.',
   'a investigação pode ficar superficial, aceitando a primeira explicação do cliente sem aprofundar as causas.',
   'a investigação em excesso pode soar como interrogatório e deixar o interlocutor na defensiva.',
   'Pergunta para chegar às causas',
   'Explique por que está perguntando e intercale as perguntas com devolutivas do que já entendeu.',
   'Para cada problema relatado, faça ao menos duas perguntas de aprofundamento antes de propor algo.'),
  ('Q2_TRANSPARENTE', 'NE', 0, 2, 'C', 2, 'TRANSPARENTE',
   'Comunica abertamente limites, premissas, riscos, custos e avaliações, sem promessas irrealistas.',
   'Omitir riscos, custos ou premissas inviáveis para fechar o negócio compromete a confiança quando a verdade aparece.',
   'riscos, custos ou limites podem ficar sem ser ditos, o que compromete a confiança mais adiante.',
   'a transparência em excesso pode virar "sincericídio", expondo problemas internos sem necessidade.',
   'Fala com franqueza sobre limites e riscos',
   'Seja franco sobre o que afeta o cliente; assuntos internos da sua organização não precisam entrar na conversa.',
   'Ao apresentar a solução, declare prazo, custo e um risco real, mesmo que o cliente não pergunte.'),
  ('Q2_CRITERIOSO', 'ND', 0, 2, 'P', 1, 'CRITERIOSO',
   'Avalia e executa segundo padrões técnicos, metodológicos e éticos bem definidos, com base em evidências.',
   'Conduzir o diagnóstico com desleixo ou alterar critérios sem justificativa técnica compromete a isenção do trabalho.',
   'o diagnóstico pode ser conduzido com menos rigor, com critérios que mudam sem justificativa técnica.',
   'o critério em excesso pode virar dogmatismo metodológico, sem considerar particularidades legítimas do cliente.',
   'Avalia com base em critérios e evidências',
   'Antes de aplicar o critério, pergunte se há alguma particularidade do cliente que o método precisa considerar.',
   'Defina os critérios de avaliação antes de começar e registre a evidência que sustenta cada conclusão.'),
  ('Q2_ESTRUTURADO', 'NE', 0, 2, 'P', 1, 'ESTRUTURADO',
   'Conduz o serviço por etapas lógicas, com métodos e roteiros validados.',
   'Uma condução caótica, que pula etapas essenciais da investigação, compromete a qualidade do diagnóstico.',
   'a condução pode ficar desordenada, pulando etapas importantes da investigação.',
   'a estrutura em excesso pode virar leitura mecânica de roteiros, sem olhar para o cliente.',
   'Conduz o trabalho por etapas claras',
   'Use o roteiro como guia, e não como texto a ser lido: mantenha o olhar no cliente e adapte a ordem quando fizer sentido.',
   'Leve para cada reunião um roteiro com as etapas previstas e confira, ao final, se todas foram cumpridas.'),
  ('Q2_DISCIPLINADO', 'NE', 0, 2, 'P', 2, 'DISCIPLINADO',
   'Mantém com constância a rotina combinada: retornos, registros e acompanhamentos em dia.',
   'Inconstância no acompanhamento, retornos esquecidos e descaso com os registros corroem a confiança do cliente.',
   'pode haver inconstância no acompanhamento, com retornos esquecidos e registros em atraso.',
   'a disciplina em excesso pode virar rigidez com rotinas e horários, ignorando urgências ou momentos de crise do cliente.',
   'Cumpre a rotina de retornos e registros',
   'Mantenha a cadência, mas abra uma exceção consciente quando o cliente estiver em uma urgência.',
   'Agende os retornos combinados no momento em que os promete e registre cada contato no mesmo dia.'),
  ('Q2_ADAPTAVEL', 'ND', 0, 2, 'E', 1, 'ADAPTÁVEL',
   'Ajusta a condução diante de imprevistos ou de mudanças de rota pedidas pelo cliente, sem perder o método.',
   'Recusar-se a alterar a pauta por apego ao roteiro impede o atendimento de acompanhar o que o cliente precisa.',
   'pode haver apego rígido ao roteiro, com dificuldade de alterar a pauta quando o cliente traz algo novo.',
   'a adaptação em excesso pode levar a concessões que ferem normas contratuais ou prazos importantes.',
   'Ajusta a condução diante de imprevistos',
   'Antes de ceder a um pedido, confira se ele respeita o contrato, as normas e os prazos assumidos.',
   'Quando o cliente trouxer um tema novo, reorganize a pauta na hora e diga o que fica para depois.'),
  ('Q2_PONDERADO', 'NE', 0, 2, 'E', 1, 'PONDERADO',
   'Julga e decide com moderação e bom senso, emitindo recomendações equilibradas.',
   'Opiniões extremadas e julgamentos precipitados tiram a credibilidade do diagnóstico.',
   'podem surgir opiniões extremadas ou julgamentos precipitados durante o diagnóstico.',
   'a ponderação em excesso pode virar cautela demais, sem um posicionamento firme quando a decisão exige clareza.',
   'Emite pareceres sóbrios e equilibrados',
   'Depois de pesar os lados, declare a sua recomendação: o cliente espera um posicionamento.',
   'Antes de emitir um parecer, liste um ponto a favor e um contra, e só então conclua.'),
  ('Q2_CONSULTIVO', 'NE', 0, 2, 'E', 2, 'CONSULTIVO',
   'Atua como conselheiro de confiança: une diagnóstico técnico, escuta ativa e cuidado com a relação para construir a solução junto com o cliente.',
   'Limitar-se a anotar pedidos ou a oferecer pacotes prontos reduz o atendimento a uma simples transação.',
   'o atendimento pode se limitar a anotar pedidos ou a oferecer soluções prontas, sem construir junto com o cliente.',
   'a postura consultiva em excesso pode soar professoral ou invadir decisões de gestão que não fazem parte do escopo.',
   'Constrói a solução junto com o cliente',
   'Aconselhe dentro do escopo combinado e pergunte antes de opinar sobre decisões que são do cliente.',
   'Em cada reunião, faça ao menos uma pergunta que leve o cliente a refletir sobre a causa do problema, e não só sobre o pedido.'),
  ('Q3_CORDIAL', 'ND', 0, 3, 'A', 1, 'CORDIAL',
   'Encerra a interação com polidez e calor humano, agradecendo o tempo dedicado pelo cliente.',
   'Uma despedida seca, ou um encerramento focado apenas na assinatura, apaga a boa impressão construída no atendimento.',
   'o encerramento pode ser abrupto ou seco, focado apenas na assinatura ou na conclusão da tarefa.',
   'a cordialidade em excesso pode prolongar a despedida e reter um cliente que está com pressa.',
   'Encerra com polidez e calor humano',
   'Observe os sinais de pressa do cliente e encerre com uma despedida breve e sincera.',
   'Antes de encerrar, agradeça pelo tempo do cliente e despeça-se olhando para ele.'),
  ('Q3_AUTENTICO', 'NE', 0, 3, 'A', 1, 'AUTÊNTICO',
   'Age com sinceridade no encerramento, sem discursos artificiais nem falsas promessas.',
   'Cortesia de fachada, frases prontas e sorrisos forçados no fechamento levantam a suspeita de que a atenção era apenas um roteiro comercial.',
   'o fechamento pode soar artificial, com frases prontas e cortesia de fachada.',
   'a autenticidade em excesso pode virar sinceridade sem filtro, com desabafos que não interessam ao cliente.',
   'Fecha com sinceridade, sem falsas promessas',
   'Seja verdadeiro sobre o que diz respeito ao cliente; desabafos internos não cabem no fechamento.',
   'Troque a frase pronta de encerramento por um comentário sincero sobre o que foi tratado.'),
  ('Q3_DISPONIVEL', 'NE', 0, 3, 'A', 2, 'DISPONÍVEL',
   'Coloca-se à disposição para dúvidas e suporte depois do atendimento, deixando os canais de contato abertos.',
   'A postura de "tarefa cumprida", sem responder às dúvidas posteriores, faz o cliente sentir-se descartado depois da venda.',
   'pode transmitir uma postura de "tarefa cumprida", sem abertura para dúvidas e acompanhamento posteriores.',
   'a disponibilidade em excesso pode levar a promessas de atendimento a qualquer hora, além da capacidade real.',
   'Fica à disposição após o atendimento',
   'Combine canal e prazo de resposta realistas, em vez de prometer disponibilidade irrestrita.',
   'Ao encerrar, diga por qual canal e em quanto tempo o cliente pode contar com o seu retorno.'),
  ('Q3_ORIENTADOR', 'ND', 0, 3, 'C', 1, 'ORIENTADOR',
   'Dá direção segura sobre os próximos passos, os prazos e as responsabilidades no encerramento.',
   'Um encerramento vago deixa o cliente sem saber como será a continuidade do trabalho.',
   'o encerramento pode ficar vago, sem deixar claros os próximos passos e os prazos.',
   'a orientação em excesso pode soar diretiva, como se o cliente recebesse ordens.',
   'Orienta sobre os próximos passos',
   'Apresente os próximos passos como proposta e confirme se fazem sentido para o cliente.',
   'Feche cada atendimento com os próximos passos, os prazos e quem é responsável por cada um.'),
  ('Q3_DIDATICO', 'NE', 0, 3, 'C', 1, 'DIDÁTICO',
   'Traduz informações e relatórios complexos em explicações simples e ilustrativas.',
   'Uma apresentação hermética, cheia de jargão técnico e sem tradução prática, impede o cliente de usar o resultado.',
   'os resultados podem ser apresentados de forma hermética, com jargão técnico e sem tradução prática.',
   'a didática em excesso pode soar condescendente, explicando o básico como se o cliente fosse leigo.',
   'Traduz o complexo em explicações simples',
   'Ajuste a profundidade ao público: pergunte o nível de detalhe desejado antes de explicar.',
   'Para cada dado técnico apresentado, diga em uma frase o que ele significa para o negócio do cliente.'),
  ('Q3_ALINHADO', 'NE', 0, 3, 'C', 2, 'ALINHADO',
   'Confere, antes de fechar, se as duas partes têm o mesmo entendimento sobre os termos e as expectativas.',
   'Fechar por pressuposição, sem confirmar se o cliente entendeu e concorda, abre espaço para divergências depois.',
   'o fechamento pode ocorrer por pressuposição, sem confirmar se o cliente entendeu e concorda com o combinado.',
   'o alinhamento em excesso pode virar rechecagem repetida de pontos já acordados, o que transmite insegurança.',
   'Confirma o entendimento antes de fechar',
   'Faça uma única síntese final dos acordos, sem voltar várias vezes ao mesmo ponto.',
   'Antes de fechar, resuma escopo, prazo e primeira entrega e peça a confirmação do cliente.'),
  ('Q3_EFICAZ', 'ND', 0, 3, 'P', 1, 'EFICAZ',
   'Entrega de forma concreta o resultado combinado, comprovando a solução da demanda inicial.',
   'Uma entrega incompleta, ou que não resolve a necessidade que motivou a contratação, frustra a expectativa central do cliente.',
   'a entrega pode ficar incompleta ou não resolver a necessidade que motivou a contratação.',
   'o foco em excesso no resultado pode levar a apresentar só os números, com frieza, sem considerar a experiência das pessoas envolvidas.',
   'Entrega o resultado combinado',
   'Ao apresentar o resultado, reconheça também o esforço e a experiência da equipe do cliente no processo.',
   'No fechamento, compare a entrega com o que foi combinado no início e mostre a evidência de cada item.'),
  ('Q3_RESOLUTIVO', 'NE', 0, 3, 'P', 1, 'RESOLUTIVO',
   'Foca a solução: resolve com firmeza as objeções e as pendências que impedem o fechamento.',
   'Deixar pontas soltas na negociação trava o fechamento por questões menores.',
   'podem ficar pontas soltas na negociação, travando o fechamento por questões menores.',
   'a resolutividade em excesso pode virar pressão pelo fechamento, atropelando o tempo de validação do cliente.',
   'Resolve as pendências do fechamento',
   'Resolva o que depende de você e respeite o tempo de validação do cliente, sem pressionar pela assinatura.',
   'Liste as pendências abertas e proponha, para cada uma, uma solução e um prazo ainda na reunião.'),
  ('Q3_PONTUAL', 'NE', 0, 3, 'P', 2, 'PONTUAL',
   'Cumpre com rigor os horários das reuniões e os prazos de entrega combinados.',
   'Atrasos nas entregas finais geram descrédito sobre o compromisso assumido.',
   'podem ocorrer atrasos em reuniões ou entregas finais, gerando descrédito sobre o compromisso assumido.',
   'a pontualidade em excesso pode levar a encerrar a reunião no horário exato, mesmo com uma dúvida importante em aberto.',
   'Cumpre horários e prazos combinados',
   'Se surgir uma dúvida importante no fim do horário, combine com o cliente como tratá-la antes de encerrar.',
   'Registre os prazos na agenda com um dia de folga e avise com antecedência se houver qualquer risco de atraso.'),
  ('Q3_COERENTE', 'ND', 0, 3, 'E', 1, 'COERENTE',
   'Mantém harmonia entre o que foi dito, o que foi prometido e o que é entregue, sem contradições.',
   'A contradição entre a promessa feita e o que consta no contrato gera desconfiança imediata.',
   'pode haver contradição entre o que foi prometido e o que é formalizado ou entregue, o que gera desconfiança.',
   'a coerência em excesso pode virar inflexibilidade para rever pequenos detalhes operacionais de última hora.',
   'Mantém coerência entre discurso e entrega',
   'Mantenha os compromissos centrais e aceite rever detalhes operacionais quando isso ajudar o cliente.',
   'Antes de fechar, releia o que prometeu ao longo do atendimento e confira se tudo está na proposta final.'),
  ('Q3_CONSISTENTE', 'NE', 0, 3, 'E', 1, 'CONSISTENTE',
   'Mantém o mesmo padrão de atenção e de rigor do início ao fim do atendimento.',
   'A queda de atenção e de cortesia logo depois da assinatura faz o cliente sentir-se descartado.',
   'a atenção e a cortesia podem cair depois que o acordo é fechado, e o cliente tende a se sentir descartado.',
   'a consistência em excesso pode prolongar as conversas de encerramento em momentos que pedem agilidade.',
   'Mantém o mesmo padrão do início ao fim',
   'Mantenha o padrão, mas ajuste a duração do encerramento ao tempo de que o cliente dispõe.',
   'Trate a última reunião com o mesmo cuidado da primeira: prepare-se para ela e chegue com a mesma energia.'),
  ('Q3_INTEGRADOR', 'NE', 0, 3, 'E', 2, 'INTEGRADOR',
   'Articula os diferentes envolvidos na decisão e alinha a passagem para a etapa seguinte ao atendimento.',
   'Fechar com uma única pessoa, ignorando o impacto nas demais áreas do cliente, compromete a implantação.',
   'o fechamento pode ser feito com uma única pessoa, sem considerar o impacto nas demais áreas do cliente.',
   'a integração em excesso pode incluir pessoas ou instâncias desnecessárias na validação e atrasar o fechamento.',
   'Alinha todos os envolvidos na decisão',
   'Envolva apenas quem decide ou é diretamente afetado: mais vozes do que o necessário atrasam o fechamento.',
   'Antes de fechar, pergunte quem mais precisa ser envolvido e combine como cada área será informada.');

-- Textos e documentos: cada publicação é uma versão; só uma fica em uso
-- (ativo = 1) por chave. Sem versão em uso, vale o original do sistema.
CREATE TABLE IF NOT EXISTS ipa_conteudos (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    criado_em  DATETIME     NOT NULL,                 -- data e hora em UTC
    tipo       VARCHAR(10)  NOT NULL,                 -- doc (referência da IA) | texto (texto fixo do relatório)
    chave      VARCHAR(60)  NOT NULL,                 -- ex.: estilo_A | estilo.A.descricao
    conteudo   MEDIUMTEXT   NOT NULL,
    arquivo    VARCHAR(190) NULL,                     -- nome do arquivo enviado (documentos)
    autor      VARCHAR(190) NOT NULL DEFAULT '',
    ativo      TINYINT(1)   NOT NULL DEFAULT 0,
    KEY idx_conteudo_chave (tipo, chave, ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conferência final: todos os itens devem aparecer com "ok".
SELECT 'tabela ipa_atividades (registro de atividades)' AS item,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_atividades') = 1, 'ok', 'FALTA') AS situacao
UNION ALL SELECT 'tabela ipa_palavras (palavras do instrumento)',
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_palavras') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'palavras em uso (devem ser pelo menos 36)',
       (SELECT CONCAT(COUNT(*), IF(COUNT(*) >= 36, ' - ok', ' - FALTA')) FROM ipa_palavras WHERE excluido_em IS NULL)
UNION ALL SELECT 'tabela ipa_conteudos (textos e documentos)',
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_conteudos') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'palavras do Núcleo Duro por estilo em cada momento',
       IFNULL((SELECT valor FROM ipa_config WHERE chave = 'palavras_nd'), 'FALTA');
