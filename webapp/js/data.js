/* ============================================================
   IPA — Base metodológica (Abordagem ACP)
   Conteúdo extraído dos documentos oficiais das Fases 1 a 8.
   Palavras do instrumento: matriz do segmento Vendas Consultivas B2B
   (dez/26) — 12 do Núcleo Duro (nd: true) e 24 do Núcleo Específico.
   ============================================================ */

const ACP = {};

/* Estilos e identidade visual (paleta validada p/ acessibilidade) */
ACP.STYLES = {
    A: { key: 'A', nome: 'Centrado na Atenção',      curto: 'Atenção',      cor: '#d9a400', necessidade: 'Autoestima' },
    C: { key: 'C', nome: 'Centrado na Comunicação',  curto: 'Comunicação',  cor: '#e8401a', necessidade: 'Segurança' },
    P: { key: 'P', nome: 'Centrado no Procedimento', curto: 'Procedimento', cor: '#2952cc', necessidade: 'Tratamento justo' },
    E: { key: 'E', nome: 'Centrado no Equilíbrio Dinâmico', curto: 'Equilíbrio Dinâmico', cor: '#0e9f6e', necessidade: 'Integração das três' }
};

/* Quadros: 12 palavras por momento; cada palavra tem id único,
   estilo e descrições usadas nas Fases 6 e 7 do relatório. */
ACP.QUADROS = [
    {
        id: 1, momento: 'Início do atendimento',
        objetivo: 'estabelecer rapport e empatia, acolhendo o cliente e alinhando expectativas iniciais',
        enfase: 'A',
        enfaseTexto: 'Neste momento inicial a variável Atenção se sobressai, seguida pela Comunicação — o Procedimento se restringe aos trâmites administrativos de registro.',
        palavras: [
            { id: 'Q1_RECEPTIVO',      w: 'RECEPTIVO',       st: 'A', nd: true , sig: 'Prontidão e abertura para receber o cliente e as suas demandas logo no primeiro contato, com postura aberta e escuta sem interrupções.', risco: 'Frieza na postura, olhar preso a telas ou anotações e sinais de impaciência no primeiro contato fecham a porta da relação antes de ela começar.' },
            { id: 'Q1_ACOLHEDOR',      w: 'ACOLHEDOR',       st: 'A', nd: false, sig: 'Capacidade de transmitir conforto e segurança emocional desde a recepção, com calor humano e tom de voz tranquilizador.', risco: 'Um atendimento distante, de tom burocrático e insensível ao estresse do cliente faz com que ele se sinta tratado como um mero contrato.' },
            { id: 'Q1_PROXIMO',        w: 'PRÓXIMO',         st: 'A', nd: false, sig: 'Capacidade de encurtar o distanciamento corporativo e mostrar-se acessível, adaptando a linguagem ao contexto do cliente.', risco: 'Uma postura fria, cerimoniosa demais ou desinteressada da realidade do cliente mantém a relação no plano puramente transacional.' },
            { id: 'Q1_CLARO',          w: 'CLARO',           st: 'C', nd: true , sig: 'Transmite mensagens diretas e sem ambiguidade na abordagem inicial, com linguagem simples e ritmo adequado.', risco: 'Uma comunicação confusa, cheia de siglas internas e falas pouco audíveis, deixa o cliente desorientado logo no início.' },
            { id: 'Q1_CONCISO',        w: 'CONCISO',         st: 'C', nd: false, sig: 'Expressa o essencial com poucas palavras, indo direto ao ponto e valorizando o tempo do interlocutor.', risco: 'A prolixidade na abertura consome o tempo da reunião com informações que não interessam ao cliente.' },
            { id: 'Q1_ARTICULADO',     w: 'ARTICULADO',      st: 'C', nd: false, sig: 'Conecta as ideias de forma lógica, fluida e convincente, demonstrando domínio do assunto.', risco: 'Uma fala hesitante, com vícios de linguagem e ideias desconexas, transmite despreparo.' },
            { id: 'Q1_ORGANIZADO',     w: 'ORGANIZADO',      st: 'P', nd: true , sig: 'Prepara com método a pauta, os materiais e os dados necessários para iniciar o atendimento com ordem e sequência.', risco: 'Desorganização visível de materiais ou links, atraso para começar e falta de informações básicas sobre o cliente passam imagem de improviso.' },
            { id: 'Q1_PREPARADO',      w: 'PREPARADO',       st: 'P', nd: false, sig: 'Conhece previamente o histórico do cliente, o setor em que atua e o perfil dos interlocutores antes do primeiro contato.', risco: 'Chegar à reunião sem conhecer o segmento da empresa ou trocando o nome dos interlocutores compromete a credibilidade desde o início.' },
            { id: 'Q1_ANALITICO',      w: 'ANALÍTICO',       st: 'P', nd: false, sig: 'Examina criticamente dados, indicadores e informações do cliente antes de formular hipóteses.', risco: 'Emitir opiniões precoces sobre a empresa, sem analisar os dados concretos, leva a diagnósticos superficiais.' },
            { id: 'Q1_PROATIVO',       w: 'PROATIVO',        st: 'E', nd: true , sig: 'Toma a iniciativa de se conectar com o cliente e de conduzir a abertura, antes que surjam dúvidas ou barreiras.', risco: 'A passividade, à espera de que o cliente tome a iniciativa, deixa o início do atendimento sem condução.' },
            { id: 'Q1_ESTRATEGICO',    w: 'ESTRATÉGICO',     st: 'E', nd: false, sig: 'Conecta a abordagem inicial aos desafios e aos objetivos de negócio do cliente.', risco: 'Uma abordagem estritamente transacional, focada apenas em preço ou em pacotes prontos, reduz o valor percebido do atendimento.' },
            { id: 'Q1_SINTONIZADO',    w: 'SINTONIZADO',     st: 'E', nd: false, sig: 'Percebe o clima emocional, a cultura e o perfil do interlocutor e ajusta o tom de voz, o ritmo e a formalidade.', risco: 'Manter o mesmo tom diante de um interlocutor apressado, tenso ou preocupado mostra desconexão com o momento dele.' }
        ]
    },
    {
        id: 2, momento: 'Durante o atendimento',
        objetivo: 'executar os procedimentos com competência técnica, mantendo o ouvir ativo e a atenção às reações do cliente',
        enfase: 'P',
        enfaseTexto: 'Neste momento a variável Procedimento assume relativa predominância, mas com presença importante e concomitante da Comunicação e da Atenção.',
        palavras: [
            { id: 'Q2_ATENCIOSO',      w: 'ATENCIOSO',       st: 'A', nd: true , sig: 'Mantém presença e foco contínuos no interlocutor durante o atendimento, acompanhando também os sinais não verbais.', risco: 'Dispersar-se com celular ou e-mail durante a reunião transmite descaso pelo que o cliente está dizendo.' },
            { id: 'Q2_EMPATICO',       w: 'EMPÁTICO',        st: 'A', nd: false, sig: 'Compreende o momento emocional e as pressões vividas pelo interlocutor, validando as suas dificuldades.', risco: 'Frieza metódica, julgamento precipitado das falhas do cliente e desdém pelas suas angústias afastam o interlocutor.' },
            { id: 'Q2_DEDICADO',       w: 'DEDICADO',        st: 'A', nd: false, sig: 'Empenha-se em dar o melhor suporte ao cliente, acompanhando com zelo os detalhes da solução.', risco: 'Atendimento superficial, acompanhamento desleixado das etapas e respostas genéricas mostram que o caso do cliente não é prioridade.' },
            { id: 'Q2_EXPLICATIVO',    w: 'EXPLICATIVO',     st: 'C', nd: true , sig: 'Esclarece as razões, os métodos e as etapas durante a execução do serviço, mantendo o cliente orientado.', risco: 'Executar a parte técnica em silêncio, sem explicar o que está sendo feito, gera tensão e dúvida.' },
            { id: 'Q2_INVESTIGATIVO',  w: 'INVESTIGATIVO',   st: 'C', nd: false, sig: 'Faz perguntas que aprofundam o entendimento, para descobrir as causas e as necessidades não ditas.', risco: 'Aceitar a primeira fala do cliente, sem aprofundar as causas, leva a uma investigação superficial.' },
            { id: 'Q2_TRANSPARENTE',   w: 'TRANSPARENTE',    st: 'C', nd: false, sig: 'Comunica abertamente limites, premissas, riscos, custos e avaliações, sem promessas irrealistas.', risco: 'Omitir riscos, custos ou premissas inviáveis para fechar o negócio compromete a confiança quando a verdade aparece.' },
            { id: 'Q2_CRITERIOSO',     w: 'CRITERIOSO',      st: 'P', nd: true , sig: 'Avalia e executa segundo padrões técnicos, metodológicos e éticos bem definidos, com base em evidências.', risco: 'Conduzir o diagnóstico com desleixo ou alterar critérios sem justificativa técnica compromete a isenção do trabalho.' },
            { id: 'Q2_ESTRUTURADO',    w: 'ESTRUTURADO',     st: 'P', nd: false, sig: 'Conduz o serviço por etapas lógicas, com métodos e roteiros validados.', risco: 'Uma condução caótica, que pula etapas essenciais da investigação, compromete a qualidade do diagnóstico.' },
            { id: 'Q2_DISCIPLINADO',   w: 'DISCIPLINADO',    st: 'P', nd: false, sig: 'Mantém com constância a rotina combinada: retornos, registros e acompanhamentos em dia.', risco: 'Inconstância no acompanhamento, retornos esquecidos e descaso com os registros corroem a confiança do cliente.' },
            { id: 'Q2_ADAPTAVEL',      w: 'ADAPTÁVEL',       st: 'E', nd: true , sig: 'Ajusta a condução diante de imprevistos ou de mudanças de rota pedidas pelo cliente, sem perder o método.', risco: 'Recusar-se a alterar a pauta por apego ao roteiro impede o atendimento de acompanhar o que o cliente precisa.' },
            { id: 'Q2_PONDERADO',      w: 'PONDERADO',       st: 'E', nd: false, sig: 'Julga e decide com moderação e bom senso, emitindo recomendações equilibradas.', risco: 'Opiniões extremadas e julgamentos precipitados tiram a credibilidade do diagnóstico.' },
            { id: 'Q2_CONSULTIVO',     w: 'CONSULTIVO',      st: 'E', nd: false, sig: 'Atua como conselheiro de confiança: une diagnóstico técnico, escuta ativa e cuidado com a relação para construir a solução junto com o cliente.', risco: 'Limitar-se a anotar pedidos ou a oferecer pacotes prontos reduz o atendimento a uma simples transação.' }
        ]
    },
    {
        id: 3, momento: 'Término do atendimento',
        objetivo: 'informar resultados com clareza e verdade, encerrar com polidez e preparar a fidelização',
        enfase: 'C',
        enfaseTexto: 'No momento final a variável Comunicação predomina, seguida pela Atenção — o Procedimento administrativo se faz presente no fechamento e registros.',
        palavras: [
            { id: 'Q3_CORDIAL',        w: 'CORDIAL',         st: 'A', nd: true , sig: 'Encerra a interação com polidez e calor humano, agradecendo o tempo dedicado pelo cliente.', risco: 'Uma despedida seca, ou um encerramento focado apenas na assinatura, apaga a boa impressão construída no atendimento.' },
            { id: 'Q3_AUTENTICO',      w: 'AUTÊNTICO',       st: 'A', nd: false, sig: 'Age com sinceridade no encerramento, sem discursos artificiais nem falsas promessas.', risco: 'Cortesia de fachada, frases prontas e sorrisos forçados no fechamento levantam a suspeita de que a atenção era apenas um roteiro comercial.' },
            { id: 'Q3_DISPONIVEL',     w: 'DISPONÍVEL',      st: 'A', nd: false, sig: 'Coloca-se à disposição para dúvidas e suporte depois do atendimento, deixando os canais de contato abertos.', risco: 'A postura de "tarefa cumprida", sem responder às dúvidas posteriores, faz o cliente sentir-se descartado depois da venda.' },
            { id: 'Q3_ORIENTADOR',     w: 'ORIENTADOR',      st: 'C', nd: true , sig: 'Dá direção segura sobre os próximos passos, os prazos e as responsabilidades no encerramento.', risco: 'Um encerramento vago deixa o cliente sem saber como será a continuidade do trabalho.' },
            { id: 'Q3_DIDATICO',       w: 'DIDÁTICO',        st: 'C', nd: false, sig: 'Traduz informações e relatórios complexos em explicações simples e ilustrativas.', risco: 'Uma apresentação hermética, cheia de jargão técnico e sem tradução prática, impede o cliente de usar o resultado.' },
            { id: 'Q3_ALINHADO',       w: 'ALINHADO',        st: 'C', nd: false, sig: 'Confere, antes de fechar, se as duas partes têm o mesmo entendimento sobre os termos e as expectativas.', risco: 'Fechar por pressuposição, sem confirmar se o cliente entendeu e concorda, abre espaço para divergências depois.' },
            { id: 'Q3_EFICAZ',         w: 'EFICAZ',          st: 'P', nd: true , sig: 'Entrega de forma concreta o resultado combinado, comprovando a solução da demanda inicial.', risco: 'Uma entrega incompleta, ou que não resolve a necessidade que motivou a contratação, frustra a expectativa central do cliente.' },
            { id: 'Q3_RESOLUTIVO',     w: 'RESOLUTIVO',      st: 'P', nd: false, sig: 'Foca a solução: resolve com firmeza as objeções e as pendências que impedem o fechamento.', risco: 'Deixar pontas soltas na negociação trava o fechamento por questões menores.' },
            { id: 'Q3_PONTUAL',        w: 'PONTUAL',         st: 'P', nd: false, sig: 'Cumpre com rigor os horários das reuniões e os prazos de entrega combinados.', risco: 'Atrasos nas entregas finais geram descrédito sobre o compromisso assumido.' },
            { id: 'Q3_COERENTE',       w: 'COERENTE',        st: 'E', nd: true , sig: 'Mantém harmonia entre o que foi dito, o que foi prometido e o que é entregue, sem contradições.', risco: 'A contradição entre a promessa feita e o que consta no contrato gera desconfiança imediata.' },
            { id: 'Q3_CONSISTENTE',    w: 'CONSISTENTE',     st: 'E', nd: false, sig: 'Mantém o mesmo padrão de atenção e de rigor do início ao fim do atendimento.', risco: 'A queda de atenção e de cortesia logo depois da assinatura faz o cliente sentir-se descartado.' },
            { id: 'Q3_INTEGRADOR',     w: 'INTEGRADOR',      st: 'E', nd: false, sig: 'Articula os diferentes envolvidos na decisão e alinha a passagem para a etapa seguinte ao atendimento.', risco: 'Fechar com uma única pessoa, ignorando o impacto nas demais áreas do cliente, compromete a implantação.' }
        ]
    }
];

/* ---------- Textos padrão (Fases 1, 2 e 7) ---------- */

ACP.FASE1 = [
    'Os Estilos de Atendimento representam diferentes formas do profissional se relacionar com seus clientes, sejam eles externos ou internos, geralmente para conduzir processos de diferentes modalidades de prestação de serviços.',
    'O Estilo é uma preferência pessoal! Cada profissional tem uma preferência por um determinado Estilo. O Estilo de uma pessoa não é fácil de definir, mas muito fácil de perceber. Ele é formado por um conjunto de atributos que a pessoa apresenta e repete com frequência nos diferentes ambientes em que atua. A maior parte desses atributos são de natureza psicológica e fazem parte do que podemos chamar de sua personalidade.',
    'O estilo não vem estampado na face das pessoas, e você não nasce com ele! Na realidade, os estilos são conhecidos por inferências que fazemos a partir dos comportamentos praticados, principalmente através dos gestos e das falas. Em geral, são necessários vários contatos para que formemos uma imagem deste estilo — e esta imagem pode ser diferente para diferentes pessoas que observam os comportamentos.',
    'Com a identificação do estilo, o profissional pode reconhecer suas preferências, ampliar sua consciência e aprimorar sua atuação para oferecer um atendimento mais completo, eficaz e humanizado, apurado pela pontuação em cada um dos estilos, decorrente de suas escolhas no preenchimento do IPA — Indicador da Preferência de Atendimento.'
];

ACP.FASE2 = [
    'Apresentar o Perfil de Atendimento com base nas pontuações obtidas no IPA.',
    'Gerar consciência comportamental sobre o seu <strong>Estilo Predominante</strong> e suas interações dinâmicas.',
    'Identificar áreas de desenvolvimento e oportunidades de aprimoramento.',
    'Oferecer insights práticos para elevar a qualidade do atendimento e fortalecer a atuação profissional.'
];

/* ---------- Perfis dos estilos (Fase 4) ---------- */

ACP.PERFIS = {
    A: {
        titulo: 'Estilo Centrado na Atenção',
        descricao: [
            'No Estilo Centrado na Atenção, a variável "atenção" assume o papel de lente prioritária, por meio da qual as dimensões de comunicação e procedimento são moduladas e executadas. A postura, o gesto e a consciência tornam-se os eixos primordiais da atuação: é a prática da humanização — atender uma pessoa em sua totalidade física, emocional e social, e não apenas resolver um sintoma ou vender um serviço.',
            'Este estilo tem conexão direta com a necessidade de autoestima do cliente. Garantir e aumentar a autoestima é a chave para uma satisfação duradoura: reforçar o valor da pessoa, reconhecer seu ponto de vista e seus direitos. O rapport, estabelecido principalmente no início do atendimento através do comportamento acolhedor e atencioso, cria o clima de harmonia e confiança em que ambos se sentem à vontade.',
            'A atenção é o componente menos concreto e mais difícil de dominar do atendimento — mas é a variável que transforma um atendimento comum em uma experiência de referência, capaz de gerar lealdade e memórias positivas duradouras.'
        ],
        adequado: 'A atenção dada desperta simpatia e reciprocidade, aproxima psicologicamente e estabelece um relacionamento interpessoal positivo. Clientes atendidos com a devida atenção avaliam muito positivamente o profissional, recomendam-no e desejam ser atendidos por ele novamente — o início da fidelização.',
        inadequado: 'A falta de atenção desperta os piores sentimentos: o cliente sente-se tratado como objeto, sem importância. O excesso também prejudica — o cliente passa a desconfiar de tanto interesse. O risco típico do estilo é o paternalismo e a perda de precisão técnica quando o afeto se sobrepõe ao método.',
        autopoliciamento: 'Evitar o paternalismo e o excesso de envolvimento: desenvolver o equilíbrio entre o afeto e a precisão técnica.',
        comoSecundario: 'atua como o "aquecedor" do estilo principal: garante que a execução não perca o calor humano, suavizando a frieza técnica e protegendo o vínculo com o cliente.'
    },
    C: {
        titulo: 'Estilo Centrado na Comunicação',
        descricao: [
            'O Estilo Centrado na Comunicação coloca o processo comunicativo como o eixo em torno do qual orbitam a atenção e o procedimento. Baseia-se na premissa de que informação é confiança: o profissional atua como mediador de significados, utilizando a palavra — verbal e não verbal — para tornar conscientes as questões levantadas durante a prestação do serviço.',
            'Este estilo atende à necessidade de segurança do cliente: a comunicação eficaz esclarece dúvidas, reduz ansiedades e cria um ambiente emocional seguro. Comunicar, nesse estilo, não é apenas falar: é falar, ouvir, interpretar, ajustar, descrever, perguntar, esclarecer, acolher e orientar — com a escuta ativa como a parte mais importante do processo.',
            'O profissional que domina a "gramática do atendimento" por meio da clareza, da interatividade e da escuta deixa de ser mero executor de tarefas e passa a atuar como arquiteto de experiências humanas significativas e duradouras.'
        ],
        adequado: 'A comunicação bem conduzida transforma a informação objetiva inicial em uma conversa reveladora de necessidades e preocupações, criando confiança e empatia que permitem realizar os procedimentos com assertividade e precisão.',
        inadequado: 'O excesso de informação traz confusão, demora e desconfiança; a falta gera ansiedade e medo do desconhecido. O risco típico do estilo é a prolixidade — comunicar todos os detalhes técnicos acreditando impressionar, sem praticar o ouvir.',
        autopoliciamento: 'Evitar a prolixidade: praticar o ato de ouvir como o ato comunicativo mais poderoso — "calar para ouvir".',
        comoSecundario: 'funciona como o canal de expressão do estilo principal: dá voz e clareza às intenções, alinhando expectativas e reduzindo as ansiedades do cliente ao longo do processo.'
    },
    P: {
        titulo: 'Estilo Centrado no Procedimento',
        descricao: [
            'O profissional que adota este estilo considera o procedimento sua "bíblia de conduta": a correta realização dos protocolos técnicos e administrativos é entendida como a principal variável de um ótimo atendimento. É uma das configurações mais robustas e tecnicamente orientadas — o profissional sente-se seguro e competente porque se preparou, treinou e se habilitou.',
            'Este estilo atende à necessidade de tratamento justo: o uso de protocolos oferece segurança, equidade e conformidade. O foco intenso no "o quê" do serviço garante resolução objetiva, minimiza erros e transmite competência, seriedade e domínio técnico — em áreas críticas, como a saúde, aumenta a confiança do cliente.',
            'A crença subjacente — de que o cliente, por ser leigo, não teria como contribuir com a execução — leva o estilo a tratar atenção e comunicação como variáveis secundárias, expressas apenas através da lente do procedimento.'
        ],
        adequado: 'A eficiência e a concentração minimizam erros técnicos e administrativos; os protocolos garantem segurança jurídica e tratamento equânime; o profissional transmite competência e seriedade.',
        inadequado: 'O exagero na impessoalidade e no distanciamento desumaniza o atendimento: o cliente sente-se tratado como um número ou um objeto. A ausência de rapport viola o contrato psicológico de justiça interpessoal e gera a percepção de atendimento "robótico".',
        autopoliciamento: 'Evitar a rigidez fria: lembrar que tratar bem as pessoas é uma habilidade que se aprimora com a prática — o protocolo resolve o problema, mas é a relação que fideliza a pessoa.',
        comoSecundario: 'dá sustentação técnica ao estilo principal: garante que o calor da relação não comprometa a exatidão, a conformidade e a segurança da entrega.'
    },
    E: {
        titulo: 'Estilo Centrado no Equilíbrio Dinâmico',
        descricao: [
            'O que caracteriza este estilo é o equilíbrio dinâmico: a atuação integrada das três variáveis — atenção, comunicação e procedimento — operando concomitantemente ao longo de todo o atendimento. O profissional dá a devida atenção do início ao término, busca e fornece informações que possibilitam uma interação efetiva e afetiva, e concentra-se na execução dos procedimentos sem se descuidar das reações do cliente.',
            'O pilar do estilo é a coerência entre gesto e palavra: é ela que permite uma percepção esclarecida por parte do cliente. Quando gesto e palavra entram em contradição, provocam dúvida, desconfiança e afastamento — o caminho do detrator.',
            'O Estilo Centrado no Equilíbrio Dinâmico é a referência recomendada pelo modelo — não como prescrição, mas como orientação: nas pesquisas da Abordagem ACP, seu uso está associado aos melhores desempenhos e às melhores avaliações por parte dos clientes. Em geral, sua adoção é fruto de aprendizado, construído sobre a observação cuidadosa de acertos, erros e feedbacks dos próprios clientes.'
        ],
        adequado: 'Orientação clara às necessidades de cada cliente, escuta ativa para identificar desejos e expectativas, redução de ansiedades com informações adequadas e comunicação não verbal que denota importância, dedicação e consideração pela pessoa.',
        inadequado: 'Não foram identificados aspectos inadequados relevantes no estilo em si — o desafio é sustentá-lo: manter a coerência entre gesto e palavra sob pressão e não regredir ao estilo de conforto nas situações difíceis.',
        autopoliciamento: 'Manter a coerência entre gesto e palavra em todas as situações — inclusive sob pressão — e seguir calibrando o uso das três variáveis à situação de cada cliente.',
        comoSecundario: 'atua como modulador do estilo principal: introduz flexibilidade e leitura situacional, aproximando a conduta do padrão de referência do modelo.'
    }
};

/* ---------- Fase 7: recomendações (texto síntese) ---------- */
ACP.FASE7 = {
    padrao: [
        'Ao longo da vida profissional, todos nós adquirimos um "jeito pessoal de atender" — um padrão construído a partir de experiências bem e mal sucedidas. Ter um padrão é bom: garante um comportamento previsível e testado. Mas há uma armadilha: a abordagem se repete e atinge o resultado esperado pelo profissional — nem sempre pelo cliente. Falta uma variável nessa equação: a situação.',
        'Vivemos um mundo marcado pela impermanência. O cliente também está mudando constantemente — ele é um "alvo móvel", com novas necessidades e expectativas a cada contato. Por isso, a chance do estilo preferido sempre corresponder às necessidades do cliente vai se reduzindo com o tempo, principalmente para quem tem preferências acentuadas.',
        'A grande mudança a ser trabalhada é adquirir versatilidade nas formas de atender. Para isso, duas competências complementares precisam ser desenvolvidas: a flexibilidade — lidar com situações complexas, variáveis e imprevistas de forma positiva, mantendo mente e sentimentos abertos, sem julgamentos precipitados — e a adaptação — modificar conscientemente o comportamento habitual para atender às circunstâncias e às necessidades das pessoas, tratando-as do jeito que elas gostam de ser tratadas.'
    ]
};

/* ---------- Critérios qualificadores (Fase 4 / regras) ---------- */
ACP.CRITERIOS = {
    LIMIAR: 15,
    forteApego: (d) => `A diferença de <strong>${d} pontos</strong> entre o estilo predominante e o secundário é igual ou superior a 15 pontos. Isso indica <strong>forte apego</strong> ao estilo predominante: a tendência é manter o seu uso mesmo quando a situação exige mudança, apoiada na crença pessoal de que esta é a melhor forma de atender. Sob pressão, esse apego se traduz em rigidez comportamental — e é exatamente aí que mora o principal foco de desenvolvimento.`,
    flexivel: (d) => `A diferença de <strong>${d} pontos</strong> entre o estilo predominante e o secundário é inferior a 15 pontos. Isso indica <strong>relativa flexibilidade</strong>: a tendência é transitar do primeiro para o segundo estilo sempre que a situação exigir. Não há uma preferência rígida — há o entendimento de que é preciso ajustar a conduta para melhor atender o cliente.`,
    equilibradoNatural: 'Todas as diferenças entre as pontuações dos quatro estilos são menores que 15 pontos. Este é o padrão do <strong>Equilibrado Natural (Adaptativo)</strong>: alta flexibilidade situacional, sem apego a nenhum estilo. Dependendo da percepção do comportamento do cliente e da situação, o profissional adota o estilo que melhor se adequa àquele atendimento — inclusive variando de estilo dentro de um mesmo atendimento.',
    equilibradoModelo: 'O Estilo Centrado no Equilíbrio Dinâmico é a primeira preferência do pesquisado. Nesse caso, as diferenças de pontuação perdem peso crítico: o profissional já se alinha ao padrão de referência do modelo, integrando de maneira fluida as três variáveis do atendimento.'
};


/* ---------- Explicação da premissa dos critérios (Fase 4) ---------- */
ACP.CRITERIOS.premissa = 'Como ler este diagnóstico: o modelo compara as diferenças de pontuação entre os estilos consecutivos. O limiar de <strong>15 pontos</strong> (cerca de 7,5% do total de 198) marca a fronteira entre uma inclinação leve e um padrão rígido de conduta. Diferença igual ou maior que 15 entre a 1ª e a 2ª preferência indica <strong>forte apego</strong> ao estilo predominante — a crença de que aquela é a melhor forma de atender, mantida mesmo quando a situação pede outra conduta. Diferença menor que 15 indica <strong>trânsito natural</strong> entre o primeiro e o segundo estilo. Quando todas as diferenças são menores que 15, o perfil é <strong>Adaptativo (Equilibrado Natural)</strong>. E quando o Estilo Centrado no Equilíbrio Dinâmico é a 1ª preferência, o profissional já se alinha à referência do modelo.';

/* ---------- Autopoliciamento detalhado por estilo (Fase 8) ---------- */
ACP.PERFIS.A.comoFazer = [
    'Antes de agir pelo afeto, pergunte-se: "o que o protocolo pede aqui?" — e cumpra-o antes de personalizar.',
    'Dê um limite de tempo consciente à conversa de acolhimento e faça a transição clara para a execução técnica.',
    'Quando sentir vontade de "resolver pelo cliente", devolva o protagonismo: pergunte o que ele prefere.'
];
ACP.PERFIS.C.comoFazer = [
    'Aplique a regra dos 30 segundos: fale, pare e pergunte — transforme explicação em diálogo.',
    'Antes de detalhar tecnicamente, pergunte ao cliente o quanto ele quer saber.',
    'Pratique o silêncio ativo: ouça até o fim, sem preparar a resposta enquanto o outro fala.'
];
ACP.PERFIS.P.comoFazer = [
    'A cada etapa técnica concluída, faça contato visual e diga uma frase de conexão com o cliente.',
    'Traduza um termo técnico por vez para a linguagem do cliente.',
    'Inclua no seu checklist um item não técnico: "como o cliente está se sentindo agora?".'
];
ACP.PERFIS.E.comoFazer = [
    'Sob pressão, verifique se gesto e palavra continuam coerentes — é o primeiro ponto que cede.',
    'A cada atendimento, reavalie conscientemente qual variável a situação está pedindo mais.',
    'Compartilhe sua prática com colegas — o equilíbrio se sustenta com feedback contínuo.'
];

/* ============================================================
   Detalhamento das 36 palavras (Fases 6 e 7):
   baixo = o que significa a pontuação baixa (0 a 2)
   alto  = o que significa a valorização excessiva (9 a 11)
   A faixa de equilíbrio de referência situa-se entre 4 e 6 pontos.
   ============================================================ */
ACP.DETALHE = {
    /* ---- Q1 · Início ---- */
    Q1_RECEPTIVO:      { baixo: 'o primeiro contato pode ser percebido como frio: postura fechada, olhar voltado para telas ou anotações e sinais de impaciência ao receber o cliente.',
                         alto: 'a receptividade em excesso pode virar informalidade ou efusividade invasiva, antes mesmo de você entender a cultura da empresa cliente.' },
    Q1_ACOLHEDOR:      { baixo: 'o atendimento pode soar distante e burocrático, pouco sensível ao estresse ou ao momento vivido pelo cliente.',
                         alto: 'o acolhimento em excesso pode virar paternalismo ou solicitude sufocante, que infantiliza o interlocutor.' },
    Q1_PROXIMO:        { baixo: 'a postura pode ser lida como distante, cerimoniosa demais ou desinteressada da realidade do cliente.',
                         alto: 'a proximidade em excesso pode levar à quebra inadequada de hierarquia ou à invasão da privacidade do cliente.' },
    Q1_CLARO:          { baixo: 'a abordagem inicial pode sair confusa, com siglas internas e jargões que deixam o cliente desorientado.',
                         alto: 'a clareza em excesso pode virar simplificação redundante, que explica o óbvio e subestima o interlocutor.' },
    Q1_CONCISO:        { baixo: 'a abertura pode se alongar em informações pouco relevantes, tomando o tempo do cliente.',
                         alto: 'a concisão em excesso pode soar apressada ou monossilábica e omitir dados essenciais de contexto.' },
    Q1_ARTICULADO:     { baixo: 'a fala pode parecer hesitante ou desconexa, com vícios de linguagem que transmitem despreparo.',
                         alto: 'a articulação em excesso pode soar como oratória professoral ou pomposa, artificial ou intimidadora.' },
    Q1_ORGANIZADO:     { baixo: 'o início pode passar imagem de improviso: materiais ou links desorganizados, atraso para começar e falta de informações básicas sobre o cliente.',
                         alto: 'a organização em excesso pode virar rigidez cadastral, gastando o início da reunião com formulários antes de ouvir o cliente.' },
    Q1_PREPARADO:      { baixo: 'você pode chegar ao primeiro contato sem conhecer bem o segmento do cliente ou os interlocutores, o que compromete a credibilidade.',
                         alto: 'a preparação exibida em excesso pode soar invasiva, como se o cliente tivesse sido investigado antes da conversa.' },
    Q1_ANALITICO:      { baixo: 'há risco de superficialidade: opiniões precoces sobre a empresa, antes de analisar os dados concretos.',
                         alto: 'a análise em excesso pode virar paralisia, com exigência de muitos dados e planilhas antes de iniciar o diálogo.' },
    Q1_PROATIVO:       { baixo: 'pode haver passividade na abertura, à espera de que o cliente tome a iniciativa da conversa.',
                         alto: 'a proatividade em excesso pode virar afobação ou atropelo da fala do cliente, no desejo de conduzir a pauta.' },
    Q1_ESTRATEGICO:    { baixo: 'a abordagem pode ficar transacional, centrada em preço ou em soluções prontas, sem ligação com os objetivos do cliente.',
                         alto: 'a visão estratégica em excesso pode virar abstração teórica no primeiro contato, deixando de lado o acolhimento inicial.' },
    Q1_SINTONIZADO:    { baixo: 'pode haver desconexão com o momento do interlocutor, mantendo o mesmo tom diante de alguém apressado, tenso ou preocupado.',
                         alto: 'a sintonia em excesso pode virar imitação do interlocutor, que soa artificial ou manipuladora.' },
    /* ---- Q2 · Durante ---- */
    Q2_ATENCIOSO:      { baixo: 'pode haver dispersão durante a reunião (celular, e-mail), o que o cliente tende a ler como descaso.',
                         alto: 'a atenção em excesso pode constranger: olhar fixo demais ou interrupções constantes para checar se está tudo bem.' },
    Q2_EMPATICO:       { baixo: 'o diagnóstico pode soar frio e metódico, com julgamento precipitado das dificuldades do cliente.',
                         alto: 'a empatia em excesso pode levar você a absorver o estresse do cliente e a perder a neutralidade e a objetividade.' },
    Q2_DEDICADO:       { baixo: 'o atendimento pode parecer superficial, com respostas genéricas e pouco acompanhamento das etapas.',
                         alto: 'a dedicação em excesso pode se prender a detalhes pouco relevantes e atrasar a entrega como um todo.' },
    Q2_EXPLICATIVO:    { baixo: 'a execução pode ocorrer em silêncio, sem explicar o que está sendo feito, o que gera tensão e dúvida.',
                         alto: 'a explicação em excesso pode detalhar bastidores do método que não interessam ao cliente e atrasar a reunião.' },
    Q2_INVESTIGATIVO:  { baixo: 'a investigação pode ficar superficial, aceitando a primeira explicação do cliente sem aprofundar as causas.',
                         alto: 'a investigação em excesso pode soar como interrogatório e deixar o interlocutor na defensiva.' },
    Q2_TRANSPARENTE:   { baixo: 'riscos, custos ou limites podem ficar sem ser ditos, o que compromete a confiança mais adiante.',
                         alto: 'a transparência em excesso pode virar "sincericídio", expondo problemas internos sem necessidade.' },
    Q2_CRITERIOSO:     { baixo: 'o diagnóstico pode ser conduzido com menos rigor, com critérios que mudam sem justificativa técnica.',
                         alto: 'o critério em excesso pode virar dogmatismo metodológico, sem considerar particularidades legítimas do cliente.' },
    Q2_ESTRUTURADO:    { baixo: 'a condução pode ficar desordenada, pulando etapas importantes da investigação.',
                         alto: 'a estrutura em excesso pode virar leitura mecânica de roteiros, sem olhar para o cliente.' },
    Q2_DISCIPLINADO:   { baixo: 'pode haver inconstância no acompanhamento, com retornos esquecidos e registros em atraso.',
                         alto: 'a disciplina em excesso pode virar rigidez com rotinas e horários, ignorando urgências ou momentos de crise do cliente.' },
    Q2_ADAPTAVEL:      { baixo: 'pode haver apego rígido ao roteiro, com dificuldade de alterar a pauta quando o cliente traz algo novo.',
                         alto: 'a adaptação em excesso pode levar a concessões que ferem normas contratuais ou prazos importantes.' },
    Q2_PONDERADO:      { baixo: 'podem surgir opiniões extremadas ou julgamentos precipitados durante o diagnóstico.',
                         alto: 'a ponderação em excesso pode virar cautela demais, sem um posicionamento firme quando a decisão exige clareza.' },
    Q2_CONSULTIVO:     { baixo: 'o atendimento pode se limitar a anotar pedidos ou a oferecer soluções prontas, sem construir junto com o cliente.',
                         alto: 'a postura consultiva em excesso pode soar professoral ou invadir decisões de gestão que não fazem parte do escopo.' },
    /* ---- Q3 · Término ---- */
    Q3_CORDIAL:        { baixo: 'o encerramento pode ser abrupto ou seco, focado apenas na assinatura ou na conclusão da tarefa.',
                         alto: 'a cordialidade em excesso pode prolongar a despedida e reter um cliente que está com pressa.' },
    Q3_AUTENTICO:      { baixo: 'o fechamento pode soar artificial, com frases prontas e cortesia de fachada.',
                         alto: 'a autenticidade em excesso pode virar sinceridade sem filtro, com desabafos que não interessam ao cliente.' },
    Q3_DISPONIVEL:     { baixo: 'pode transmitir uma postura de "tarefa cumprida", sem abertura para dúvidas e acompanhamento posteriores.',
                         alto: 'a disponibilidade em excesso pode levar a promessas de atendimento a qualquer hora, além da capacidade real.' },
    Q3_ORIENTADOR:     { baixo: 'o encerramento pode ficar vago, sem deixar claros os próximos passos e os prazos.',
                         alto: 'a orientação em excesso pode soar diretiva, como se o cliente recebesse ordens.' },
    Q3_DIDATICO:       { baixo: 'os resultados podem ser apresentados de forma hermética, com jargão técnico e sem tradução prática.',
                         alto: 'a didática em excesso pode soar condescendente, explicando o básico como se o cliente fosse leigo.' },
    Q3_ALINHADO:       { baixo: 'o fechamento pode ocorrer por pressuposição, sem confirmar se o cliente entendeu e concorda com o combinado.',
                         alto: 'o alinhamento em excesso pode virar rechecagem repetida de pontos já acordados, o que transmite insegurança.' },
    Q3_EFICAZ:         { baixo: 'a entrega pode ficar incompleta ou não resolver a necessidade que motivou a contratação.',
                         alto: 'o foco em excesso no resultado pode levar a apresentar só os números, com frieza, sem considerar a experiência das pessoas envolvidas.' },
    Q3_RESOLUTIVO:     { baixo: 'podem ficar pontas soltas na negociação, travando o fechamento por questões menores.',
                         alto: 'a resolutividade em excesso pode virar pressão pelo fechamento, atropelando o tempo de validação do cliente.' },
    Q3_PONTUAL:        { baixo: 'podem ocorrer atrasos em reuniões ou entregas finais, gerando descrédito sobre o compromisso assumido.',
                         alto: 'a pontualidade em excesso pode levar a encerrar a reunião no horário exato, mesmo com uma dúvida importante em aberto.' },
    Q3_COERENTE:       { baixo: 'pode haver contradição entre o que foi prometido e o que é formalizado ou entregue, o que gera desconfiança.',
                         alto: 'a coerência em excesso pode virar inflexibilidade para rever pequenos detalhes operacionais de última hora.' },
    Q3_CONSISTENTE:    { baixo: 'a atenção e a cortesia podem cair depois que o acordo é fechado, e o cliente tende a se sentir descartado.',
                         alto: 'a consistência em excesso pode prolongar as conversas de encerramento em momentos que pedem agilidade.' },
    Q3_INTEGRADOR:     { baixo: 'o fechamento pode ser feito com uma única pessoa, sem considerar o impacto nas demais áreas do cliente.',
                         alto: 'a integração em excesso pode incluir pessoas ou instâncias desnecessárias na validação e atrasar o fechamento.' }
};


/* ============================================================
   Frases comportamentais curtas — usadas NO RELATÓRIO no lugar
   das palavras do instrumento (o questionário mantém as palavras).
   ============================================================ */
ACP.FRASE = {
    /* ---- Q1 · Início ---- */
    Q1_RECEPTIVO:      'Recebe o cliente com abertura e disponibilidade',
    Q1_ACOLHEDOR:      'Acolhe com calor humano e tom tranquilizador',
    Q1_PROXIMO:        'Mostra-se acessível e próximo do cliente',
    Q1_CLARO:          'Explica o objetivo do encontro com clareza',
    Q1_CONCISO:        'Vai direto ao ponto na abertura',
    Q1_ARTICULADO:     'Encadeia as ideias com lógica e fluência',
    Q1_ORGANIZADO:     'Chega com pauta e materiais em ordem',
    Q1_PREPARADO:      'Estuda o cliente antes do primeiro contato',
    Q1_ANALITICO:      'Analisa os dados antes de opinar',
    Q1_PROATIVO:       'Toma a iniciativa na abertura',
    Q1_ESTRATEGICO:    'Liga a conversa aos objetivos do negócio',
    Q1_SINTONIZADO:    'Ajusta tom e ritmo ao interlocutor',
    /* ---- Q2 · Durante ---- */
    Q2_ATENCIOSO:      'Mantém foco total no interlocutor',
    Q2_EMPATICO:       'Compreende as pressões vividas pelo cliente',
    Q2_DEDICADO:       'Acompanha com zelo os detalhes do caso',
    Q2_EXPLICATIVO:    'Explica o porquê de cada etapa',
    Q2_INVESTIGATIVO:  'Pergunta para chegar às causas',
    Q2_TRANSPARENTE:   'Fala com franqueza sobre limites e riscos',
    Q2_CRITERIOSO:     'Avalia com base em critérios e evidências',
    Q2_ESTRUTURADO:    'Conduz o trabalho por etapas claras',
    Q2_DISCIPLINADO:   'Cumpre a rotina de retornos e registros',
    Q2_ADAPTAVEL:      'Ajusta a condução diante de imprevistos',
    Q2_PONDERADO:      'Emite pareceres sóbrios e equilibrados',
    Q2_CONSULTIVO:     'Constrói a solução junto com o cliente',
    /* ---- Q3 · Término ---- */
    Q3_CORDIAL:        'Encerra com polidez e calor humano',
    Q3_AUTENTICO:      'Fecha com sinceridade, sem falsas promessas',
    Q3_DISPONIVEL:     'Fica à disposição após o atendimento',
    Q3_ORIENTADOR:     'Orienta sobre os próximos passos',
    Q3_DIDATICO:       'Traduz o complexo em explicações simples',
    Q3_ALINHADO:       'Confirma o entendimento antes de fechar',
    Q3_EFICAZ:         'Entrega o resultado combinado',
    Q3_RESOLUTIVO:     'Resolve as pendências do fechamento',
    Q3_PONTUAL:        'Cumpre horários e prazos combinados',
    Q3_COERENTE:       'Mantém coerência entre discurso e entrega',
    Q3_CONSISTENTE:    'Mantém o mesmo padrão do início ao fim',
    Q3_INTEGRADOR:     'Alinha todos os envolvidos na decisão'
};


/* ============================================================
   Orientações de desenvolvimento ÚNICAS por comportamento:
   moderar    = como calibrar quando a prática é supervalorizada
   fortalecer = como elevá-la rumo à faixa de equilíbrio (4 a 6)
   Usadas na Fase 7 do relatório (sem repetição entre itens).
   ============================================================ */
ACP.ACAO = {
    /* ---- Q1 · Início ---- */
    Q1_RECEPTIVO:      { moderar: 'Antes de se soltar, observe o grau de formalidade do interlocutor e da empresa: comece sóbrio e ajuste o tom ao que ele demonstrar.', fortalecer: 'Nos primeiros minutos, afaste telas e anotações, mantenha o olhar no cliente e deixe que ele exponha o motivo da reunião sem interrompê-lo.' },
    Q1_ACOLHEDOR:      { moderar: 'Acolha e devolva o protagonismo: depois da recepção, pergunte ao cliente como ele prefere conduzir a conversa, em vez de decidir por ele.', fortalecer: 'Crie um ritual mínimo de recepção: cumprimente pelo nome, ajuste o tom de voz e reconheça o momento do cliente antes de entrar na pauta.' },
    Q1_PROXIMO:        { moderar: 'Deixe que o cliente defina o grau de proximidade: evite perguntas pessoais e intimidade antes de ele dar abertura.', fortalecer: 'Use a linguagem e os exemplos do próprio cliente e mostre envolvimento pessoal com a busca da solução para a equipe dele.' },
    Q1_CLARO:          { moderar: 'Pergunte o que o cliente já conhece antes de explicar: assim você evita repetir o óbvio.', fortalecer: 'Abra a reunião dizendo, em uma frase e sem siglas, qual é o objetivo do encontro, e confirme se ficou claro.' },
    Q1_CONCISO:        { moderar: 'Depois da síntese, verifique se faltou contexto: pergunte se o cliente quer que você detalhe algum ponto.', fortalecer: 'Prepare uma fala de abertura de até dois minutos com o escopo e o objetivo, e corte o que não ajuda o cliente a decidir.' },
    Q1_ARTICULADO:     { moderar: 'Troque parte do discurso por perguntas: fluência demais pode intimidar, e o diálogo aproxima.', fortalecer: 'Organize a fala em três blocos (cenário, desafio e solução) e ensaie a passagem de um para o outro antes da reunião.' },
    Q1_ORGANIZADO:     { moderar: 'Deixe formulários e cadastros para depois da escuta inicial: primeiro o cliente, depois o registro.', fortalecer: 'Antes de cada reunião, confira pauta, materiais e acessos (sala ou link) e tenha à mão os dados básicos do cliente.' },
    Q1_PREPARADO:      { moderar: 'Use o que estudou para fazer boas perguntas, não para exibir dados: cite apenas o que for útil à conversa.', fortalecer: 'Reserve alguns minutos antes de cada primeiro contato para levantar o setor, as notícias recentes e o perfil dos interlocutores.' },
    Q1_ANALITICO:      { moderar: 'Defina o mínimo de dados necessário para começar e avance com hipóteses declaradas como provisórias.', fortalecer: 'Antes de opinar, consulte ao menos dois indicadores do cliente e fundamente neles a sua primeira leitura.' },
    Q1_PROATIVO:       { moderar: 'Conduza a abertura com perguntas e pausas: dê tempo para o cliente concluir antes de avançar na pauta.', fortalecer: 'Inicie você a conversa: cumprimente, proponha a pauta e faça a primeira pergunta sobre a necessidade do cliente.' },
    Q1_ESTRATEGICO:    { moderar: 'Comece pelo acolhimento e pelo caso concreto; traga a visão de longo prazo depois que o cliente se sentir ouvido.', fortalecer: 'Na abertura, pergunte que resultado de negócio o cliente espera e relacione a sua proposta a esse objetivo.' },
    Q1_SINTONIZADO:    { moderar: 'Ajuste o ritmo e o tom, mas preserve o seu jeito: acompanhar o cliente não é imitá-lo.', fortalecer: 'Nos primeiros instantes, observe se o cliente está apressado, tenso ou receptivo e ajuste o ritmo e a formalidade a isso.' },
    /* ---- Q2 · Durante ---- */
    Q2_ATENCIOSO:      { moderar: 'Cheque o conforto do cliente em momentos-chave, não a todo instante, e alterne o olhar entre a pessoa e as anotações.', fortalecer: 'Silencie as notificações na reunião e anote os pontos-chave sem perder o contato visual com quem fala.' },
    Q2_EMPATICO:       { moderar: 'Acolha a dificuldade do cliente e volte ao método: reconheça o que ele sente e retome a análise objetiva.', fortalecer: 'Antes de propor qualquer solução, reconheça em voz alta o desafio que o cliente descreveu.' },
    Q2_DEDICADO:       { moderar: 'Separe o que é essencial do que é acabamento: combine o prazo da entrega e não o sacrifique por detalhes.', fortalecer: 'Em cada etapa, dê ao cliente um retorno específico sobre o caso dele, e não uma resposta padrão.' },
    Q2_EXPLICATIVO:    { moderar: 'Explique o porquê de cada etapa em uma frase e aprofunde só se o cliente pedir.', fortalecer: 'Ao iniciar cada etapa, diga o que será feito e para que serve, e pergunte se ficou alguma dúvida.' },
    Q2_INVESTIGATIVO:  { moderar: 'Explique por que está perguntando e intercale as perguntas com devolutivas do que já entendeu.', fortalecer: 'Para cada problema relatado, faça ao menos duas perguntas de aprofundamento antes de propor algo.' },
    Q2_TRANSPARENTE:   { moderar: 'Seja franco sobre o que afeta o cliente; assuntos internos da sua organização não precisam entrar na conversa.', fortalecer: 'Ao apresentar a solução, declare prazo, custo e um risco real, mesmo que o cliente não pergunte.' },
    Q2_CRITERIOSO:     { moderar: 'Antes de aplicar o critério, pergunte se há alguma particularidade do cliente que o método precisa considerar.', fortalecer: 'Defina os critérios de avaliação antes de começar e registre a evidência que sustenta cada conclusão.' },
    Q2_ESTRUTURADO:    { moderar: 'Use o roteiro como guia, e não como texto a ser lido: mantenha o olhar no cliente e adapte a ordem quando fizer sentido.', fortalecer: 'Leve para cada reunião um roteiro com as etapas previstas e confira, ao final, se todas foram cumpridas.' },
    Q2_DISCIPLINADO:   { moderar: 'Mantenha a cadência, mas abra uma exceção consciente quando o cliente estiver em uma urgência.', fortalecer: 'Agende os retornos combinados no momento em que os promete e registre cada contato no mesmo dia.' },
    Q2_ADAPTAVEL:      { moderar: 'Antes de ceder a um pedido, confira se ele respeita o contrato, as normas e os prazos assumidos.', fortalecer: 'Quando o cliente trouxer um tema novo, reorganize a pauta na hora e diga o que fica para depois.' },
    Q2_PONDERADO:      { moderar: 'Depois de pesar os lados, declare a sua recomendação: o cliente espera um posicionamento.', fortalecer: 'Antes de emitir um parecer, liste um ponto a favor e um contra, e só então conclua.' },
    Q2_CONSULTIVO:     { moderar: 'Aconselhe dentro do escopo combinado e pergunte antes de opinar sobre decisões que são do cliente.', fortalecer: 'Em cada reunião, faça ao menos uma pergunta que leve o cliente a refletir sobre a causa do problema, e não só sobre o pedido.' },
    /* ---- Q3 · Término ---- */
    Q3_CORDIAL:        { moderar: 'Observe os sinais de pressa do cliente e encerre com uma despedida breve e sincera.', fortalecer: 'Antes de encerrar, agradeça pelo tempo do cliente e despeça-se olhando para ele.' },
    Q3_AUTENTICO:      { moderar: 'Seja verdadeiro sobre o que diz respeito ao cliente; desabafos internos não cabem no fechamento.', fortalecer: 'Troque a frase pronta de encerramento por um comentário sincero sobre o que foi tratado.' },
    Q3_DISPONIVEL:     { moderar: 'Combine canal e prazo de resposta realistas, em vez de prometer disponibilidade irrestrita.', fortalecer: 'Ao encerrar, diga por qual canal e em quanto tempo o cliente pode contar com o seu retorno.' },
    Q3_ORIENTADOR:     { moderar: 'Apresente os próximos passos como proposta e confirme se fazem sentido para o cliente.', fortalecer: 'Feche cada atendimento com os próximos passos, os prazos e quem é responsável por cada um.' },
    Q3_DIDATICO:       { moderar: 'Ajuste a profundidade ao público: pergunte o nível de detalhe desejado antes de explicar.', fortalecer: 'Para cada dado técnico apresentado, diga em uma frase o que ele significa para o negócio do cliente.' },
    Q3_ALINHADO:       { moderar: 'Faça uma única síntese final dos acordos, sem voltar várias vezes ao mesmo ponto.', fortalecer: 'Antes de fechar, resuma escopo, prazo e primeira entrega e peça a confirmação do cliente.' },
    Q3_EFICAZ:         { moderar: 'Ao apresentar o resultado, reconheça também o esforço e a experiência da equipe do cliente no processo.', fortalecer: 'No fechamento, compare a entrega com o que foi combinado no início e mostre a evidência de cada item.' },
    Q3_RESOLUTIVO:     { moderar: 'Resolva o que depende de você e respeite o tempo de validação do cliente, sem pressionar pela assinatura.', fortalecer: 'Liste as pendências abertas e proponha, para cada uma, uma solução e um prazo ainda na reunião.' },
    Q3_PONTUAL:        { moderar: 'Se surgir uma dúvida importante no fim do horário, combine com o cliente como tratá-la antes de encerrar.', fortalecer: 'Registre os prazos na agenda com um dia de folga e avise com antecedência se houver qualquer risco de atraso.' },
    Q3_COERENTE:       { moderar: 'Mantenha os compromissos centrais e aceite rever detalhes operacionais quando isso ajudar o cliente.', fortalecer: 'Antes de fechar, releia o que prometeu ao longo do atendimento e confira se tudo está na proposta final.' },
    Q3_CONSISTENTE:    { moderar: 'Mantenha o padrão, mas ajuste a duração do encerramento ao tempo de que o cliente dispõe.', fortalecer: 'Trate a última reunião com o mesmo cuidado da primeira: prepare-se para ela e chegue com a mesma energia.' },
    Q3_INTEGRADOR:     { moderar: 'Envolva apenas quem decide ou é diretamente afetado: mais vozes do que o necessário atrasam o fechamento.', fortalecer: 'Antes de fechar, pergunte quem mais precisa ser envolvido e combine como cada área será informada.' }
};

/* ============================================================
   Palavras cadastradas pela Administração
   O servidor devolve, junto com a confirmação do acesso, as 36
   palavras que valem para o segmento da empresa (Núcleo Duro +
   Núcleo Específico). Elas substituem as embutidas acima.
   A estrutura é conferida antes — 3 momentos de 12 palavras, 3
   por estilo, sem repetição — e, se algo não bater, as embutidas
   continuam valendo. Devolve true quando a matriz foi aplicada.
   ============================================================ */
ACP.aplicarMatriz = function (m) {
    try {
        if (!Array.isArray(m) || m.length !== 3) return false;
        const det = {}, frase = {}, acao = {}, quadros = [], vistos = new Set();
        for (let i = 0; i < 3; i++) {
            const ps = (m[i] && m[i].palavras) || [];
            if (ps.length !== 12) return false;
            const cont = { A: 0, C: 0, P: 0, E: 0 };
            const lista = [];
            for (const p of ps) {
                if (!p || !p.id || !p.w || !(p.st in cont) || vistos.has(String(p.id))) return false;
                const id = String(p.id);
                vistos.add(id); cont[p.st]++;
                det[id] = { baixo: p.baixo || '', alto: p.alto || '' };
                frase[id] = p.frase || String(p.w);
                acao[id] = { moderar: p.moderar || '', fortalecer: p.fortalecer || '' };
                lista.push({ id, w: String(p.w), st: p.st, nd: !!p.nd, sig: p.sig || '', risco: p.risco || '' });
            }
            if (Object.keys(cont).some(k => cont[k] !== 3)) return false;
            quadros.push(lista);
        }
        quadros.forEach((lista, i) => { ACP.QUADROS[i].palavras = lista; });
        ACP.DETALHE = det; ACP.FRASE = frase; ACP.ACAO = acao;
        return true;
    } catch (e) { return false; }
};

/* ============================================================
   Textos fixos que a Administração pode alterar (aba "Textos e
   documentos"): nome do instrumento, nomes das classificações,
   objetivo e ênfase de cada momento e os textos dos 4 estilos.

   Os textos deste arquivo são os ORIGINAIS. O servidor envia só
   o que foi alterado ({ chave: valor }) e ACP.aplicarTextos
   coloca cada valor no lugar; o que não veio volta ao original.
   Os valores são texto simples: quem exibe é que escapa o HTML.
   ============================================================ */
ACP.INSTRUMENTO = 'Indicador da Preferência de Atendimento';
ACP.CLASSIFICACOES = {
    FORTE_APEGO: 'Forte apego ao estilo predominante', FLEXIVEL: 'Perfil flexível',
    EQUILIBRADO_NATURAL: 'Equilíbrio natural', EQUILIBRADO_MODELO: 'Equilibrado modelo'
};

ACP.TEXTOS = (function () {
    const escHtml = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const paragrafos = v => String(v).split(/\n\s*\n/).map(x => x.replace(/\s*\n\s*/g, ' ').trim()).filter(Boolean);
    const linhas = v => String(v).split('\n').map(x => x.trim()).filter(Boolean);
    const nomeOriginal = ACP.INSTRUMENTO, fase1Original = ACP.FASE1.slice();
    const lista = [];
    const item = (chave, grupo, rotulo, max, nLinhas, ler, gravar, dica) =>
        lista.push({ chave, grupo, rotulo, max, linhas: nLinhas, ler, gravar, dica: dica || '' });

    item('instrumento.nome', 'geral', 'Nome do instrumento', 80, 1,
        () => ACP.INSTRUMENTO,
        v => { ACP.INSTRUMENTO = v; ACP.FASE1 = fase1Original.map(p => p.split(nomeOriginal).join(escHtml(v))); },
        'Aparece depois da sigla IPA na tela inicial do questionário, no cabeçalho do relatório e no e-mail de convite.');
    [['FORTE_APEGO', 'diferença de 15 pontos ou mais para o 2º estilo'],
     ['FLEXIVEL', 'diferença menor que 15 pontos para o 2º estilo'],
     ['EQUILIBRADO_NATURAL', 'todas as diferenças menores que 15 pontos'],
     ['EQUILIBRADO_MODELO', 'Equilíbrio Dinâmico em 1º lugar']].forEach(([k, quando]) =>
        item('classificacao.' + k, 'geral', 'Nome da classificação — ' + quando, 60, 1,
            () => ACP.CLASSIFICACOES[k], v => { ACP.CLASSIFICACOES[k] = v; },
            'Aparece no relatório individual, na visão coletiva e nas listas da Administração e da Área da Empresa.'));

    ACP.QUADROS.forEach(q => {
        item('momento.' + q.id + '.objetivo', 'momentos', q.momento + ' — objetivo do momento', 300, 2,
            () => q.objetivo, v => { q.objetivo = v; },
            'Completa a frase "o objetivo deste momento é …". Comece com letra minúscula e não termine com ponto.');
        item('momento.' + q.id + '.enfase', 'momentos', q.momento + ' — ênfase esperada', 500, 3,
            () => q.enfaseTexto, v => { q.enfaseTexto = v; },
            'Frase completa sobre a variável que se sobressai neste momento.');
    });

    ['A', 'C', 'P', 'E'].forEach(k => {
        const p = ACP.PERFIS[k], g = 'estilo' + k;
        item('estilo.' + k + '.descricao', g, 'Descrição do estilo', 3500, 12,
            () => p.descricao.join('\n\n'), v => { p.descricao = paragrafos(v); },
            'Separe os parágrafos com uma linha em branco.');
        item('estilo.' + k + '.adequado', g, 'Quando o estilo funciona bem', 900, 4, () => p.adequado, v => { p.adequado = v; });
        item('estilo.' + k + '.inadequado', g, 'Pontos de vigilância', 900, 4, () => p.inadequado, v => { p.inadequado = v; });
        item('estilo.' + k + '.comoSecundario', g, 'Papel como estilo secundário', 500, 3, () => p.comoSecundario, v => { p.comoSecundario = v; },
            'Completa a frase "Com N pontos, o estilo ' + ACP.STYLES[k].curto + ' …". Comece com letra minúscula.');
        item('estilo.' + k + '.autopoliciamento', g, 'Autopoliciamento', 500, 3, () => p.autopoliciamento, v => { p.autopoliciamento = v; });
        item('estilo.' + k + '.comoFazer', g, 'Autopoliciamento na prática', 900, 4,
            () => p.comoFazer.join('\n'), v => { p.comoFazer = linhas(v); },
            'Uma ação por linha.');
    });
    lista.forEach(t => { t.padrao = t.ler(); });      // guarda o original de cada texto
    return lista;
})();

/* Aplica os textos alterados; devolve quantos foram trocados. */
ACP.aplicarTextos = function (t) {
    let n = 0;
    t = (t && typeof t === 'object') ? t : {};
    ACP.TEXTOS.forEach(x => {
        const v = typeof t[x.chave] === 'string' ? t[x.chave].trim() : '';
        try { x.gravar(v !== '' ? v : x.padrao); if (v !== '') n++; } catch (e) { /* um texto com problema não derruba os demais */ }
    });
    return n;
};
