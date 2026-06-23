# AgendaSaúde — Sistema de Agendamento Inclusivo

Sistema web de agendamento de consultas desenvolvido como Atividade Extensionista II
(Tecnologia Aplicada à Inclusão Digital – Projeto) do Centro Universitário Internacional UNINTER.

---

## Sobre o projeto

O AgendaSaúde tem como objetivo facilitar o agendamento de consultas no Posto de Saúde
do Bairro São Francisco, em Torres-RS, com foco em acessibilidade para idosos, pessoas
com deficiência e usuários com baixa escolaridade.

**Setor de aplicação:** Posto de Saúde do Bairro São Francisco, Torres-RS

**ODS contemplados:** 03 (Saúde e bem-estar) e 10 (Redução das desigualdades)

---

## Funcionalidades

- Cadastro e agendamento de consultas para pacientes
- Fila virtual com prioridade social (idosos, gestantes, pessoas com deficiência)
- Painel administrativo para recepção e médicos definirem prioridade de atendimento
- Leitura em voz alta (Web Speech API) para acessibilidade
- Acesso via QR Code
- Guia de uso ilustrado
- Formulário de feedback da comunidade

---

## Demonstração

A pasta `/demo` contém uma página de teste pública onde é possível criar um paciente
fictício ou usar uma conta pré-existente para simular o fluxo completo de agendamento,
sem necessidade de dados reais.

---

## Tecnologias utilizadas

- HTML, CSS, JavaScript (frontend)
- PHP 8.1+ (backend / API REST)
- MySQL 5.7+ ou MariaDB 10.4+ (banco de dados)
- Web Speech API (acessibilidade de leitura em voz alta)

---

## Estrutura do projeto

```
admin/      → painel de gestão (recepção e médico)
api/        → endpoints PHP (autenticação, agendamentos, horários, feedbacks)
banco/      → schema.sql e seed.php para criação e população do banco
css/        → folha de estilos
js/         → scripts (agendamento, QR Code, leitura em voz alta)
demo/       → página de demonstração pública
*.html      → páginas do sistema voltadas ao paciente
```

---

## Como executar localmente

### Pré-requisitos

- PHP 8.1 ou superior
- MySQL 5.7+ ou MariaDB 10.4+
- Servidor web com suporte a PHP (Apache/XAMPP ou servidor embutido do PHP)

### Passos

**1. Crie o banco de dados**

```sql
CREATE DATABASE agendasaude CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**2. Importe o schema**

```bash
mysql -u root -p agendasaude < banco/schema.sql
```

**3. Configure as credenciais do banco**

Edite `api/config.php` com o host, nome do banco, usuário e senha do seu ambiente.
As configurações padrão apontam para `localhost` com usuário `root` sem senha.

**4. Popule os dados iniciais**

Execute via linha de comando a partir da raiz do projeto:

```bash
php banco/seed.php
```

> O acesso ao diretório `banco/` via navegador é bloqueado por `.htaccess` por segurança.

**5. Inicie o servidor**

```bash
php -S localhost:8000
```

Acesse em: [http://localhost:8000](http://localhost:8000)

### Credenciais de teste (geradas pelo seed)

| Perfil       | Usuário / CPF        | Senha       |
|--------------|----------------------|-------------|
| Admin        | admin                | Posto@2024  |
| Recepção     | recepcao             | Recep@2024  |
| Médico (CG)  | dr.roberto           | Saude@2024  |
| Médico (Ped) | dra.patricia         | Saude@2024  |
| Médico (Gin) | dra.fernanda         | Saude@2024  |
| Paciente     | 741.852.963-00       | Teste@2024  |
| Paciente     | 963.741.852-00       | Teste@2024  |

> Todos os nomes, CPFs e telefones do seed são fictícios.

---

## Autor

Giovani Santos da Silva
RU: 5381741
CST em Ciência de Dados — UNINTER
