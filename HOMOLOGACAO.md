# Branch `homologacao` — cópia da produção para testes

Este branch nasceu em 11/12/2026 como **retrato exato do código de produção**
(pastas `admin/`, `api/`, `empresa/`, `home/`, `painel/`, `tutorial/` e
`webapp/` na raiz). A pasta `marca/` (logos, ícones e imagens de
compartilhamento da marca ACPE) foi acrescentada na homologação e precisa ser
enviada junto com as outras. Tudo o que for alterado aqui é testado na homologação antes
de ir para a produção.

O código vem do repositório; **os dados ficam no servidor** (banco MySQL e
relatórios arquivados) e precisam ser copiados lá, pelos passos abaixo.

## Montar a homologação no servidor (HostGator / cPanel)

1. **Banco novo.** cPanel → *Bancos de dados MySQL*: crie um banco só para a
   homologação (ex.: `SEUUSUARIO_ipahml`) e dê todos os privilégios ao usuário
   do banco.
2. **Copiar os dados.** phpMyAdmin → abra o banco da **produção** → *Exportar*
   (método rápido, formato SQL) e baixe o arquivo. Depois abra o banco **novo**
   → *Importar* e envie esse arquivo. São 8 tabelas: `ipa_respostas`,
   `ipa_respostas_palavras`, `ipa_360`, `ipa_360_palavras`, `ipa_empresas`,
   `ipa_gestores`, `ipa_admins` e `ipa_login_log`.
3. **Pasta nova.** Gerenciador de arquivos: crie uma pasta ao lado da produção
   (ex.: `ipa-hml/`) e extraia nela o zip deste branch.
4. **Configuração.** Copie o `api/config.php` da produção para
   `ipa-hml/api/config.php` e troque **apenas** `DB_NAME` (e `DB_USER` /
   `DB_PASS`, se criou outro usuário). As chaves podem ficar iguais.
5. **Relatórios arquivados.** Copie a pasta `api/arquivos/` da produção para
   `ipa-hml/api/arquivos/` (relatórios em HTML separados por empresa).
6. **Recursos novos (só na homologação).** No phpMyAdmin, no banco **da
   homologação**, importe estes três arquivos, nesta ordem:
   - `api/migracao-funcionarios.sql`: tabela `ipa_funcionarios`, três colunas
     em `ipa_respostas` e uma em `ipa_empresas`.
   - `api/migracao-segmentos.sql`: tabelas `ipa_segmentos`,
     `ipa_segmento_funcoes` e `ipa_config`, a coluna do segmento em
     `ipa_empresas` e `ipa_funcionarios`, o cargo do funcionário
     (`ipa_funcionarios.cargo`) e a marca de exclusão (`excluido_em`) em
     `ipa_empresas`, `ipa_gestores`, `ipa_funcionarios`, `ipa_respostas` e
     `ipa_360`. **Se você a importou antes de 12/dez/2026, importe de novo**:
     só o cargo e a exclusão das avaliações 360° serão acrescentados.
   - `api/migracao-administracao.sql`: tabela `ipa_atividades` (registro de
     atividades: quem fez o quê e quando), tabela `ipa_palavras` (as palavras
     do instrumento, já com as 36 do conjunto padrão), a configuração
     `palavras_nd` e a tabela `ipa_conteudos` (versões dos documentos da IA e
     dos textos fixos do relatório; começa vazia). **Se você a importou antes
     de 13/dez/2026, importe de novo**: só o que falta será acrescentado.
   - `api/migracao-acesso.sql`: tabela `ipa_senha_tokens` (links de "Esqueci
     a senha"; guarda só o hash do código), a coluna `acesso_admin` em
     `ipa_gestores` (responsável que também entra na Administração) e a
     coluna `senha_alterada_em` em `ipa_gestores` e `ipa_admins`.

   As quatro só acrescentam: nada do que veio da produção é apagado ou alterado.
   Podem ser importadas mais de uma vez sem erro, e cada uma termina com uma
   tabela de conferência.
7. **Conferir.** Abra `ipa-hml/api/api.php?action=status`: deve mostrar o banco
   conectado, `migracao_funcionarios: ok`, `migracao_segmentos: ok`,
   `migracao_administracao: ok` e `migracao_acesso: ok`. A mesma
   tela informa o tempo de espera em vigor e se a IA e o envio de e-mails estão
   configurados.

Sem o passo 6 o sistema continua funcionando exatamente como a produção; as
telas novas apenas avisam qual migração ainda não foi importada.

Os códigos das empresas e as contas de acesso são os mesmos da produção, porque
vieram junto com os dados: os links `webapp/index.html?e=CODIGO` funcionam na
pasta nova, e o que for preenchido nela grava só no banco da homologação.

## Cuidados

- A cópia contém **dados reais de pessoas** (LGPD): mantenha a pasta com a mesma
  proteção da produção e não divulgue o endereço.
- Para atualizar a homologação com dados mais recentes, repita os passos 2 e 5.

## O que a homologação tem a mais que a produção

Recursos trazidos da homologação antiga (a pasta `homologacao/`, removida deste
branch em 12/dez/2026 e ainda guardada no branch de desenvolvimento), agora dentro do
sistema de produção:

- **Área da Empresa → aba "Funcionários e convites":** cadastro de funcionários
  com código exclusivo (link pessoal `webapp/index.html?f=CODIGO`), convites por
  e-mail (todos, por área, por segmento ou individual), envio do relatório
  completo e escolha da forma de entrega (automática ou pelo responsável).
- **Duas chaves de acesso ao IPA:** o link aberto da empresa (`?e=`) e o link
  pessoal do funcionário (`?f=`). Só o link pessoal aplica o tempo de espera.
- **Relatório Resumido** de uma página na tela final e **Relatório Completo**
  com anexo dos 4 estilos; PDF direto em fluxo contínuo.
- **Análise personalizada da IA** em chamada separada (não atrasa o envio das
  respostas), com textos de referência em `api/referencia/`.
- **Login independente por pasta:** produção e homologação no mesmo domínio não
  compartilham sessão.
- **Login independente por área:** a Administração e a Área da Empresa têm
  sessões separadas. Abrir as duas no mesmo navegador não faz um acesso
  substituir o outro — antes, entrar como responsável de uma empresa fazia a
  aba "Relatórios por empresa" do administrador mostrar sempre os profissionais
  daquela empresa, qualquer que fosse a empresa escolhida. Um pedido que cite
  outra empresa sem sessão de administrador agora é recusado.

Controles da Administração (em etapas):

- **Área da Empresa → aba "Visão coletiva da equipe":** o responsável vê o
  estudo coletivo da própria empresa e baixa o PDF, sem depender do
  administrador. É o mesmo estudo da aba "Relatórios por empresa" da
  Administração (o cálculo fica em `webapp/js/estudo.js`, usado pelas duas
  telas). Não depende de migração.
- **Administração → aba "Registro de atividades":** quem fez o quê e quando —
  entradas (inclusive as recusadas), cadastros, alterações com "antes → depois",
  exclusões, restaurações, convites e envios, da Administração e da Área da
  Empresa. Filtros por período, pessoa, tipo, empresa e texto; exporta planilha
  CSV. Somente leitura: não existe ação que altere ou apague o registro, e
  senhas e códigos de acesso nunca são gravados. Depende de
  `api/migracao-administracao.sql`; sem ela, nada é registrado e o restante
  funciona normalmente. Quem entra pela chave mestra aparece como "Chave
  mestra": para identificar cada pessoa, use contas próprias de administrador.
- **Administração → aba "Palavras":** mostra todas as palavras do
  instrumento por momento do atendimento e por estilo, com o grupo de cada uma
  (Núcleo Duro ou Núcleo Específico), e permite alterar os textos, substituir
  palavras e baixar a planilha (CSV). Depende de
  `api/migracao-administracao.sql`; sem ela, o sistema continua usando as
  palavras embutidas e a aba avisa que falta a migração.
  - **Quantidade:** o questionário tem sempre 3 palavras por estilo em cada
    momento (12 por momento, 36 no total) — é o que sustenta a pontuação, e o
    cálculo não mudou. O administrador define quantas dessas 3 são do Núcleo
    Duro (0 a 3); as demais são do Núcleo Específico. A mudança só é aceita
    quando todas as posições necessárias têm palavra cadastrada (as "posições
    de reserva" servem para preparar isso com antecedência).
  - **Segmentos:** o Núcleo Duro é o mesmo para todos. Cada segmento pode ter
    o próprio Núcleo Específico; quem responde recebe as palavras do segmento
    **da empresa**. Segmento sem palavras próprias (ou com o conjunto
    incompleto) e empresa sem segmento usam o conjunto padrão (Vendas
    Consultivas B2B).
  - **Alterar x substituir:** mudar só os textos mantém a mesma palavra.
    Trocar a palavra é uma substituição: a anterior sai do questionário e
    continua guardada, para que os diagnósticos já respondidos sigam com o
    texto da época. A pontuação por estilo não é afetada, e por isso a visão
    coletiva soma normalmente pessoas que responderam com palavras diferentes.
  - **IA:** o significado cadastrado é o que a IA lê; a palavra em si continua
    sem ser enviada. Toda alteração fica no Registro de atividades.
- **Administração → aba "Textos e documentos":** permite corrigir, sem mexer
  em arquivos do servidor, o que a IA consulta e os textos fixos do relatório.
  Depende de `api/migracao-administracao.sql` (tabela `ipa_conteudos`); sem
  ela, valem os originais e a aba avisa que falta a migração.
  - **Documentos de referência da IA** (síntese da metodologia, um por estilo
    e mudança comportamental): ver o texto em uso, baixar, enviar um arquivo
    novo (Word `.docx`, `.txt` ou `.md`), conferir o texto extraído antes de
    publicar, ver o histórico e voltar a uma versão anterior ou ao original.
    Os originais continuam em `api/referencia/`; a versão publicada fica no
    banco e passa a valer para as próximas análises (relatórios já gerados não
    mudam). A síntese e a mudança comportamental vão em todas as análises; o
    documento de um estilo vai quando ele é o predominante.
  - **Proteção contra conteúdo interno:** ao enviar, o sistema procura sinais
    de informação que não pode ir para a IA (valores em reais, nome de
    cliente, honorários, comissão, parceria, proposta comercial, desconto,
    faturamento, CNPJ, "confidencial"/"uso interno") e só publica depois de a
    pessoa conferir os trechos e confirmar. Também avisa quando o texto novo é
    bem menor que o atual. É uma ajuda, não substitui a leitura.
  - **Regras de redação da IA:** tom condicional, o positivo antes do negativo
    e nunca citar as palavras do instrumento continuam fixos no sistema
    (`api/lib-ia.php`) — não são alterados pelos documentos.
  - **Textos fixos do relatório:** nome do instrumento; nomes das 4
    classificações; objetivo e ênfase de cada momento; e, para cada estilo,
    descrição, "quando funciona bem", "pontos de vigilância", papel como
    secundário, autopoliciamento e as ações práticas. Com pré-visualização,
    histórico por texto e volta ao original. São texto simples (marcação HTML
    é removida). Valem para os próximos relatórios; os arquivados não mudam.
  - **O que não é alterado por aqui:** o cálculo, a regra dos 15 pontos, os
    nomes dos 4 estilos e dos 3 momentos, os títulos do relatório ("Perfil de
    Atendimento"), a página inicial (home) e os tutoriais.
  - Toda publicação, alteração e volta de versão fica no Registro de
    atividades (categoria "Textos e documentos"), sem o conteúdo do documento.

Recursos criados já neste branch (dependem de `api/migracao-segmentos.sql`):

- **Administração → aba "Segmentos e funções":** o administrador cadastra os
  segmentos e as funções de cada um. O segmento da empresa é escolhido ao criar
  ou editar a empresa; no cadastro do funcionário, segmento e função viram
  listas com essas opções.
- **Administração → aba "Configurações":** tempo de espera para um novo
  preenchimento, em dias, semanas, meses ou anos (padrão: 6 meses; 0 = sem
  espera). Vale para todas as empresas.
- **Editar e excluir:** o administrador edita empresas, responsáveis,
  funcionários e registros (nome e função). Excluir não apaga: o item some das
  telas e fica fora de todas as médias e estudos, e pode ser restaurado no
  quadro "Excluídos". Excluir uma empresa leva junto seus responsáveis,
  funcionários e registros; restaurar devolve exatamente o que saiu com ela.
- **Cadastro do funcionário:** o segmento e a função são listas (a função
  traz as opções do segmento escolhido); o **cargo** é digitado pelo
  responsável da empresa.
- **Avaliações 360°:** o administrador também pode excluir e restaurar, no
  quadro "Avaliações 360° desta empresa" da aba "Relatórios por empresa".
- **Palavras do segmento B2B (12/dez/2026):** as 36 palavras do formulário são
  as do segmento Vendas Consultivas B2B (12 do Núcleo Duro e 24 do Núcleo
  Específico), com os textos de cada palavra nos relatórios. Os diagnósticos
  já respondidos continuam no banco com as palavras antigas e seguem nos
  indicadores pela pontuação gravada.
- **Nome do instrumento:** "Indicador do Perfil de Atendimento" (padrão do
  sistema; a Administração pode trocar na aba "Textos e documentos"). Os
  relatórios já gerados continuam com o nome que tinham quando foram feitos. Os
  documentos originais de referência da IA (`api/referencia/`) também usam o
  nome novo; um documento publicado pela Administração na aba "Textos e
  documentos" vale no lugar do original e não é alterado.
- **Palavras em ordem aleatória:** nos três momentos do IPA (e no 360°), a
  posição das palavras muda a cada exibição.
- **Novo nome do quarto estilo:** "Estilo Centrado no Equilíbrio Dinâmico" nas
  telas, nos relatórios e na IA. No banco o valor gravado continua
  `Equilibrado`, para não quebrar os registros que vieram da produção.

- **Marca ACPE (12/dez/2026):**
  - pasta `marca/` na raiz do sistema, com os ícones (`favicon.*`,
    `apple-touch-icon.png`, `android-chrome-*.png`, `site.webmanifest`), as
    imagens de compartilhamento (`og-image.jpg`, `og-image-quadrada.jpg`), a
    fonte das capas (`fontes/`) e as logos (`logo-acpe.png` para fundo claro, `logo-acpe-fundo-escuro.png` para
    fundo escuro e para os e-mails);
  - todas as páginas (home, administração, área da empresa, painel,
    questionário, 360° e tutoriais) usam esses ícones, mostram a logo ACPE no
    topo e têm o título e as metatags de compartilhamento da marca. Os demais
    textos das páginas não mudaram;
  - as metatags de compartilhamento usam o endereço completo da **produção**
    (`https://itthrive.com.br/vipedia/...`), porque as redes sociais exigem
    endereço completo. A miniatura só aparece depois que a pasta `marca/`
    estiver publicada nesse endereço;
  - os e-mails de convite e de relatório completo têm visual novo (cabeçalho
    com a logo, faixa das quatro cores, botão e rodapé), montado em
    `api/lib-entrega.php`. A logo do e-mail é carregada de
    `BASE_URL/marca/logo-acpe-fundo-escuro.png`; com as imagens bloqueadas no
    programa de e-mail, aparece o texto "ACPE". O assunto e o fluxo do n8n não
    mudaram;
  - **capas dos relatórios, só no arquivo PDF** (nunca na tela): "Síntese
    Individual" no PDF Resumido, "Análise Individual" no PDF Completo
    (inclusive o aberto pelo link do e-mail e pelas listas) e "Relatório
    Executivo · Visão Coletiva" no PDF da visão coletiva. A capa é a primeira
    página do arquivo, com colaborador ou equipe, empresa e data de emissão;
    não leva rodapé e não entra na numeração. É montada em
    `webapp/js/pdf.js`, com a fonte Figtree de `marca/fontes/`. O relatório
    360° não tem capa.
- **Aviso de sessão expirada:** na Administração e na Área da Empresa, quando
  o acesso cai (30 minutos sem uso) aparece "Sua sessão expirou" e a página
  volta para a tela de entrada, no lugar do código `nao_autorizado`.

A relação dos documentos que alimentam o sistema e o local de cada informação
está em `docs/DOCUMENTOS-DO-SISTEMA.md`.

Configurações opcionais no `api/config.php` (veja `api/config.example.php`):
`GEMINI_API_KEY` e `IA_MODELO` (análise da IA), `N8N_WEBHOOK_URL`, `N8N_TOKEN`
e `BASE_URL` (e-mails). Sem elas, o relatório sai sem a análise da IA e os
botões de e-mail avisam que o envio não está configurado.

Acesso (28/dez/2026):

- **Responsável com acesso de administrador.** Na Administração, aba
  "Administradores", o quadro "Responsáveis com acesso de administrador"
  concede ou retira o acesso. Quem tem o acesso entra na Administração com o
  **mesmo e-mail e a mesma senha** da Área da Empresa. Nenhum e-mail fica
  escrito no código: a liberação é uma marcação no cadastro do responsável
  (`ipa_gestores.acesso_admin`). A primeira liberação pode ser feita pela
  chave mestra ou direto no phpMyAdmin:
  `UPDATE ipa_gestores SET acesso_admin = 1 WHERE email IN ('...', '...');`
- **"Esqueci a senha"** nas telas de entrada da Administração e da Área da
  Empresa (`webapp/js/senha.js` e `api/lib-acesso.php`):
  - a resposta ao pedido é sempre a mesma, exista ou não o e-mail, e sai
    antes de qualquer consulta à conta;
  - o link leva um código aleatório de 256 bits depois do `#` (não vai para
    o servidor ao abrir a página nem fica no endereço); no banco fica só o
    SHA-256 dele;
  - vale 30 minutos, serve uma única vez e um pedido novo anula os anteriores;
  - limite de 3 pedidos por e-mail e 10 por IP a cada 15 minutos;
  - senha nova com 10 caracteres ou mais; são recusadas as iguais ao e-mail
    ou ao nome, as de caracteres repetidos e as muito usadas;
  - ao trocar, as sessões abertas da conta são encerradas, a pessoa recebe um
    e-mail de aviso e volta para a tela de entrada (a troca não faz o login);
  - pedidos e trocas ficam no Registro de atividades, sem a senha e sem o link.
- **Sessão conferida a cada pedido.** Conta desativada, excluída, sem o
  acesso de administrador ou com a senha trocada depois da entrada: a sessão
  aberta termina. A chave mestra não é afetada.
- **n8n.** Os e-mails de senha usam o evento `acesso_ipa`. No fluxo, nó
  "Preparar destinatários", a lista de eventos aceitos precisa incluí-lo:
  `const eventos = ['convite_ipa', 'relatorio_ipa', 'acesso_ipa'];`
  Sem isso o n8n recusa o pedido e o e-mail do link não sai.

Empresas e tabelas (28/dez/2026):

- **Segmento na lista de empresas.** Em "Empresas cadastradas", o segmento é
  escolhido na própria linha; o sistema pede confirmação e grava
  (`empresa_segmento` em `api/admin.php`, que altera só o segmento). A troca
  fica no Registro de atividades com o segmento anterior e o novo.
- **"Nova empresa" com nome que já existe.** Em vez de "Já existe um registro
  com esse nome/e-mail", a tela informa que a empresa já está cadastrada,
  mostra o segmento atual e oferece gravar nela o segmento escolhido. Se a
  empresa estiver no quadro "Empresas excluídas", orienta a restaurar.
  Nenhuma empresa duplicada é criada.
- **Tabelas com "+" e "−"** (`webapp/js/tabela.js`, usado pela Administração
  e pela Área da Empresa). Cada registro ocupa uma linha, sem quebra, com as
  informações principais; o "+" abre os demais dados logo abaixo e o "−" os
  oculta. O botão do cabeçalho abre ou oculta todos. Os registros abertos
  continuam abertos quando a lista é recarregada depois de uma ação.
  - Os botões de ação ficam na linha em tela larga e vão para dentro do "+"
    no celular.
  - No celular a linha não passa da largura da tela: o texto que não couber
    termina em "…" e aparece inteiro ao abrir o registro.
  - As colunas principais são marcadas no cabeçalho de cada tabela
    (`data-p`, `data-p="l"`, `data-a`); quem monta as linhas não muda.
  - Vale também para a tabela "Cada pessoa em relação à média do grupo" da
    Visão coletiva (`webapp/js/estudo.js`, nas duas áreas) e para as três
    tabelas do Relatório 360° da Área da Empresa.
  - **PDF e impressão saem com a tabela inteira**, com todas as colunas e sem
    os botões: a cópia usada pelo gerador de PDF e a impressão do navegador
    ignoram o "+". Os documentos gerados continuam iguais aos de antes.
- Não há mudança no banco nem nos cálculos.


Entrega do relatório completo (29/dez/2026):

- **Cinco formas de entrega**, escolhidas pelo responsável no cartão "Entrega
  do relatório completo" da Área da Empresa (coluna `ipa_empresas.rel_envio`):
  - `auto` — por e-mail, ao final do preenchimento (já existia);
  - `gestor` — somente quando o responsável enviar (já existia; padrão);
  - `lider` — em reunião conduzida pelo próprio líder da área;
  - `workshop` — em workshop conduzido pela Equipe ACPE;
  - `prazo` — por e-mail, N dias após a conclusão do IPA.
- Em `lider` e `workshop` nada é enviado sozinho: o relatório fica arquivado,
  o funcionário é avisado na tela final de como vai recebê-lo e o botão
  "📧 Relatório" da lista continua disponível. Essas duas formas funcionam
  sem a migração.
- **Entrega no prazo** (`api/migracao-entrega.sql`, coluna
  `ipa_empresas.rel_envio_dias`, de 1 a 365):
  - o prazo conta em dias de calendário, no horário de Brasília (constante
    opcional `FUSO_ENTREGA` no `api/config.php`): quem conclui no dia 10, com
    15 dias, recebe no dia 25;
  - entra o IPA mais recente de cada funcionário ativo, com o relatório
    arquivado e ainda não enviado;
  - o funcionário vê a data prevista na tela final e o responsável a vê na
    lista ("envio previsto para");
  - ao gravar um prazo que relatórios já concluídos ultrapassam, a tela
    informa quantos e quais serão enviados e pede confirmação;
  - cada relatório é reservado antes do envio e sai uma única vez; se o n8n
    falhar, a reserva é desfeita e ele volta à fila;
  - o envio usa o mesmo evento `relatorio_ipa` do n8n (nada muda no fluxo) e
    fica no Registro de atividades como feito pelo "Sistema".
- **Tarefa agendada** (`api/cron-entrega.php`): uma vez por dia, pelo cPanel
  (Tarefas Cron). Só roda como tarefa; pelo navegador responde 404. Como
  reserva, ao abrir a lista de empresas (Administração) ou de funcionários
  (Área da Empresa) o sistema confere os vencidos, no máximo a cada 10
  minutos, e envia depois de responder a tela.
  - Os links do e-mail usam `BASE_URL` do `api/config.php` ou, se vazio, o
    endereço guardado quando o responsável grava a entrega no prazo.
  - `api/api.php?action=status` mostra `migracao_entrega` e a última execução
    da tarefa (`entrega_no_prazo`).
- Não há mudança nos cálculos, nos relatórios nem na IA.

### Marca e tutoriais por aba (29/dez/2026)

- **Marca antiga retirada dos textos.** Os rodapés da Administração, do IPA e
  do 360° passam a mostrar ACPE; o mesmo vale para o título do `README.md` e
  para as menções em `ANALISE-SISTEMA-IPA.md` e no CSS. Ficam como estão, de
  propósito:
  - a pasta `home/` (página institucional antiga, sem nenhum link apontando
    para ela) — será trocada pela página nova, fora deste repositório;
  - o endereço `https://itthrive.com.br/vipedia/...` das metatags de
    compartilhamento, os caminhos de pasta e o nome do banco — são o endereço
    real do servidor e só mudam quando o site mudar de endereço.
- **Tutoriais reescritos por aba**, com telas numeradas (dados fictícios) em
  `tutorial/img/`:
  - `tutorial/admin.html` — Entrar e senha, Empresas, Responsáveis,
    Relatórios por empresa, Segmentos e funções, Palavras, Textos e
    documentos, Configurações, Administradores, Registro de atividades,
    tabelas "+/−" e segurança;
  - `tutorial/empresa.html` — Entrar e senha, Indicadores e relatórios,
    Relatório 360°, Visão coletiva, Funcionários e convites, Entrega do
    relatório completo, tabelas "+/−" e LGPD.
- **Botão "📖 Tutorial"** da Administração e da Área da Empresa: abre o
  tutorial em outra guia, já na parte da tela em uso (a aba aberta, o
  Relatório 360° ou a entrada) — `tutorial/admin.html#emp`, `#ges`, `#rel`,
  `#seg`, `#pal`, `#txt`, `#cfg`, `#adm`, `#log`, `#entrar`;
  `tutorial/empresa.html#ind`, `#col`, `#func`, `#r360`, `#entrar`. A tela de
  origem fica como estava; "Fechar o tutorial" fecha a guia.
- **Correções na Administração** encontradas ao montar as telas:
  - aba Empresas: o seletor de segmento da linha aparecia como "sem segmento"
    quando a lista de empresas chegava antes da lista de segmentos (o
    segmento estava gravado; só a exibição falhava). Agora o seletor é refeito
    quando os segmentos chegam;
  - Registro de atividades: linhas com o mesmo horário abriam juntas no "+"
    depois de atualizar a lista. Cada linha passa a ter a própria chave.
- **Remetente dos e-mails** (n8n, fora deste repositório): trocar o campo
  *From Email* dos nós "Enviar e-mail" e "Avisar administrador" para
  `IPA · ACPE <acpe@itthrive.com.br>`.
- Não há mudança no banco de dados, nos cálculos, nos relatórios nem na IA.

### Tutoriais do IPA e do 360° por etapa (29/dez/2026)

- **Tutoriais de quem responde reescritos por etapa**, no mesmo formato dos
  outros dois, com telas numeradas (dados fictícios; as palavras do
  instrumento aparecem desfocadas, porque a página abre sem senha):
  - `tutorial/atendente.html` — O seu link, Boas-vindas, Consentimento,
    Identificação, Como funciona, Os 3 quadros (vazio, ordenando, completo),
    Conclusão e relatório (com as cinco formas de entrega do relatório
    completo) e Dúvidas frequentes;
  - `tutorial/360.html` — O seu link, Início da avaliação, Os 3 quadros,
    Avaliação enviada, Anonimato e dúvidas.
- **Botão "📖 Tutorial"** do IPA e do 360°: abre o tutorial em outra guia, já
  na parte da etapa em uso — `tutorial/atendente.html#welcome`, `#consent`,
  `#cadastro`, `#instrucoes`, `#survey`, `#report`, `#link`;
  `tutorial/360.html#welcome`, `#survey`, `#done`, `#link`. O preenchimento
  continua como estava na guia de origem; "Fechar o tutorial" fecha a guia.
- **Correção na página do 360°** encontrada ao montar as telas (existe também
  na produção): faltava em `webapp/css/app.css` a regra da classe `hidden`.
  Quem entrava pelo link da empresa via um quadro vazio "Convite para
  avaliar — —" acima dos campos; quem entrava por convite individual via o
  quadro do convite e os campos repetidos. Com a regra, aparece só o que
  cabe a cada tipo de link. `app.css` passa a `?v=17` nas duas páginas.
- Não há mudança no banco de dados, nos cálculos, nos relatórios, na IA nem
  em arquivo da pasta `api/`.
