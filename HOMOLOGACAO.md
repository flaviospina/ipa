# Branch `homologacao` — cópia da produção para testes

Este branch nasceu em 11/12/2026 como **retrato exato do código de produção**
(pastas `admin/`, `api/`, `empresa/`, `home/`, `painel/`, `tutorial/` e
`webapp/` na raiz). Tudo o que for alterado aqui é testado na homologação antes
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
6. **Conferir.** Abra `ipa-hml/api/api.php?action=status`: deve mostrar o banco
   conectado e as 8 tabelas.

Os códigos das empresas e as contas de acesso são os mesmos da produção, porque
vieram junto com os dados: os links `webapp/index.html?e=CODIGO` funcionam na
pasta nova, e o que for preenchido nela grava só no banco da homologação.

## Cuidados

- A cópia contém **dados reais de pessoas** (LGPD): mantenha a pasta com a mesma
  proteção da produção e não divulgue o endereço.
- Para atualizar a homologação com dados mais recentes, repita os passos 2 e 5.
