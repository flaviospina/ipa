<?php
/* ============================================================
   IPA — Configuração do backend MySQL
   1. Copie este arquivo como  config.php  (nunca versione o real).
   2. Preencha com os dados do banco criado no cPanel do HostGator
      (MySQL Databases: crie o banco, o usuário e associe os dois).
   3. Defina uma PANEL_KEY forte (é a senha do Painel do Consultor).
   ============================================================ */

const DB_HOST = 'localhost';                    // no HostGator normalmente é localhost
const DB_NAME = 'usuario_ipa';                  // ex.: itthri00_ipa
const DB_USER = 'usuario_ipauser';              // ex.: itthri00_ipauser
const DB_PASS = 'TROQUE-ESTA-SENHA';

/* Chave de acesso do Painel do Consultor (invente uma longa e aleatória) */
const PANEL_KEY = 'TROQUE-POR-UMA-CHAVE-LONGA-E-ALEATORIA';

/* Chave da Área Administrativa (admin/ — cria empresas e gestores).
   Use uma chave DIFERENTE da PANEL_KEY, longa e aleatória. */
const ADMIN_KEY = 'TROQUE-POR-OUTRA-CHAVE-LONGA-E-ALEATORIA';

/* Opcional: análise personalizada por IA no relatório.
   Obtenha grátis em https://aistudio.google.com/apikey e cole aqui.
   Deixe '' (vazio) para desativar — o relatório funciona normalmente sem. */
const GEMINI_API_KEY = '';

/* Modelo da IA (opcional). Se o Google descontinuar este modelo, o sistema
   tenta sozinho os substitutos mais recentes. */
const IA_MODELO = 'gemini-3.8-flash';

/* ---------- E-mails (convites e relatório completo) via n8n ----------
   Cole aqui a URL de produção do nó Webhook (método POST) do seu fluxo n8n.
   Deixe '' para manter o envio de e-mails desativado. */
const N8N_WEBHOOK_URL = '';

/* Opcional: token conferido pelo n8n no cabeçalho X-Ipa-Token. */
const N8N_TOKEN = '';

/* Opcional: endereço público da pasta do sistema, usado nos links dos
   e-mails (ex.: 'https://seudominio.com.br/pasta-do-ipa'). Deixe '' para
   o sistema deduzir sozinho pelo endereço acessado. */
const BASE_URL = '';

/* Somente para testes: true gera textos fictícios sem chamar a IA /
   conta os envios sem chamar o n8n. Em uso real, deixe os dois false. */
const IA_SIMULADA = false;
const EMAIL_SIMULADO = false;

/* (opcional) Fuso usado para contar o prazo da entrega do relatório completo
   "N dias após a conclusão do IPA". Sem esta linha, vale o horário de Brasília. */
// const FUSO_ENTREGA = 'America/Sao_Paulo';
