<?php
declare(strict_types=1);

// ---------- Regras ----------

/** Quem pode ver o acompanhamento de um aluno. */
function pode_ver_aluno(array $u, string $alunoId): bool
{
    if ($u['id'] === $alunoId || eh_admin($u)) return true;
    $geridas = array_keys(orgs_geridas($u));
    if ($geridas && valor('SELECT 1 FROM membros WHERE usuario_id = ? AND org_id IN (' . marcas($geridas) . ')', array_merge([$alunoId], $geridas))) return true;
    if (valor('SELECT 1 FROM turma_alunos ta JOIN turmas t ON t.id = ta.turma_id WHERE ta.usuario_id = ? AND t.professor_id = ?', [$alunoId, $u['id']])) return true;
    return (bool) valor('SELECT 1 FROM particulares WHERE aluno_id = ? AND professor_id = ?', [$alunoId, $u['id']]);
}

function da_aulas_particulares(array $u): bool
{
    return eh_admin($u) || (bool) valor('SELECT 1 FROM particulares WHERE professor_id = ? AND ativo = 1', [$u['id']]);
}

/** Aula particular que o usuário pode alterar: a do próprio professor, ou qualquer uma para o admin. */
function aula_particular_do_professor(array $u, string $id): ?array
{
    $a = um('SELECT * FROM aulas_particulares WHERE id = ?', [$id]);
    if (!$a || ($a['professor_id'] !== $u['id'] && !eh_admin($u))) return null;
    return $a;
}

function hora(?string $dt): string
{
    return $dt ? date('H:i', strtotime($dt)) : '—';
}

function duracao(?string $ini, ?string $fim): string
{
    if (!$ini || !$fim) return '—';
    $min = max(0, (int) round((strtotime($fim) - strtotime($ini)) / 60));
    return intdiv($min, 60) . 'h' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT);
}

const ROTULO_PARTICULAR = [
    'EM_ANDAMENTO' => 'Em andamento',
    'AGUARDANDO' => 'Aguardando o responsável',
    'CONFIRMADA' => 'Confirmada pelo responsável',
    'CONTESTADA' => 'Não confirmada pelo responsável',
];
const CLASSE_PARTICULAR = ['EM_ANDAMENTO' => '', 'AGUARDANDO' => 'alerta', 'CONFIRMADA' => 'ok', 'CONTESTADA' => 'erro'];

/** Novo link de confirmação (invalida o anterior). Só o hash fica no banco. */
function novo_link_confirmacao(string $aulaId): string
{
    $token = bin2hex(random_bytes(32));
    q('UPDATE aulas_particulares SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $aulaId]);
    return url_absoluta('confirmar', ['t' => $token]);
}

/** Telefone em formato internacional para o link do WhatsApp (Brasil por padrão). */
function telefone_whatsapp(string $tel): string
{
    $d = preg_replace('/\D/', '', $tel);
    if (strlen($d) === 10 || strlen($d) === 11) $d = '55' . $d;
    return $d;
}

function mensagem_whatsapp(array $a, string $link): string
{
    return "Olá, {$a['responsavel_nome']}! A aula particular de {$a['aluno_nome']} com {$a['professor_nome']} em "
        . data_br($a['chegada']) . ' foi registrada (chegada ' . hora($a['chegada']) . ', saída ' . hora($a['saida']) . ").\n"
        . ($link !== '' ? "Veja o conteúdo da aula e confirme por este link: $link" : 'Veja o conteúdo da aula e confirme pelo botão abaixo.')
        . (!empty($a['particular_id']) ? "\nPara conversar com o professor: " . link_conversa_responsavel($a['particular_id']) : '');
}

function carregar_aula_particular(string $id): ?array
{
    return um(
        'SELECT ap.*, p.responsavel_nome, p.responsavel_telefone, al.nome AS aluno_nome, pr.nome AS professor_nome
         FROM aulas_particulares ap JOIN particulares p ON p.id = ap.particular_id
         JOIN usuarios al ON al.id = ap.aluno_id JOIN usuarios pr ON pr.id = ap.professor_id WHERE ap.id = ?',
        [$id]
    );
}

// ---------- Ações: administração ----------

function acao_criar_vinculo(): void
{
    $admin = exigir_admin();
    $falha = fn(string $m) => voltar('erro', $m, 'admin_particulares');
    // aluno: e-mail ou usuário (contas criadas sem e-mail têm só usuário, ex.: ana.souza)
    $refAluno = strtolower(trim(post('aluno') ?: post('aluno_email')));
    $nomeAluno = post('aluno_nome');
    // professor: escolhido na lista de professores cadastrados (ou, por compatibilidade, pelo e-mail/usuário)
    $prof = post('professor_id') !== ''
        ? um("SELECT u.id FROM usuarios u WHERE u.id = ? AND (EXISTS (SELECT 1 FROM professores p WHERE p.usuario_id = u.id)
              OR EXISTS (SELECT 1 FROM membros m WHERE m.usuario_id = u.id AND m.papel = 'PROFESSOR'))", [post('professor_id')])
        : (post('professor_email') !== '' ? um('SELECT id FROM usuarios WHERE email = ?', [email_de_login(post('professor_email'))]) : null);
    $respNome = post('responsavel_nome');
    $respTel = post('responsavel_telefone');
    if (!$prof) $falha('Escolha o professor na lista. Se ele não aparece, cadastre-o primeiro em Professores (ou em Alunos → Criar acessos, tipo Professor).');
    if ($refAluno === '' && mb_strlen($nomeAluno) < 2) $falha('Informe o aluno: escolha um aluno que já tem conta (e-mail ou usuário) ou escreva o nome para criar a conta.');
    if ($refAluno !== '' && str_contains($refAluno, '@') && !filter_var($refAluno, FILTER_VALIDATE_EMAIL)) $falha('E-mail do aluno inválido.');
    if (mb_strlen($respNome) < 2 || strlen(preg_replace('/\D/', '', $respTel)) < 10) $falha('Informe o nome e o telefone (com DDD) do responsável.');

    $aluno = $refAluno !== '' ? um('SELECT id FROM usuarios WHERE email = ?', [email_de_login($refAluno)]) : null;
    if (!$aluno && $refAluno !== '' && !str_contains($refAluno, '@')) $falha("Não existe aluno com o usuário \"$refAluno\". Confira o usuário ou deixe o campo vazio e escreva o nome para criar a conta.");
    $msgConta = '';
    $acessoNovo = null;
    if (!$aluno && $refAluno === '') {
        // sem e-mail: cria usuário e senha provisória, como em "Criar acessos"
        [$id, $login, $senha] = criar_conta_acesso($nomeAluno, null);
        q('UPDATE usuarios SET responsavel_nome = ? WHERE id = ?', [$respNome, $id]);
        $aluno = ['id' => $id];
        $acessoNovo = ['nome' => $nomeAluno, 'login' => $login, 'senha' => $senha, 'obs' => ''];
    } elseif (!$aluno) {
        $emailAluno = $refAluno;
        if (mb_strlen($nomeAluno) < 2) $falha('Este e-mail ainda não tem conta. Informe o nome do aluno para criarmos a conta.');
        $id = novo_id();
        // Conta criada sem senha conhecida: o aluno define a dele pelo link de nova senha.
        q('INSERT INTO usuarios (id, nome, email, senha_hash, responsavel_nome, criado_em) VALUES (?,?,?,?,?,?)',
            [$id, $nomeAluno, $emailAluno, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $respNome, agora()]);
        $aluno = ['id' => $id];
        $link = criar_link_senha($id, $admin['id']);
        $foi = enviar_email($emailAluno, 'Sua conta na ' . nome_site(),
            "Olá!\n\nCriamos uma conta para $nomeAluno na plataforma " . nome_site() . ", onde ficam registradas as aulas particulares e o acompanhamento.\n\nPara entrar, crie uma senha pelo botão abaixo. O link vale por 24 horas; depois disso, use \"Esqueci minha senha\" na tela de entrada.",
            'Criar minha senha', $link);
        $msgConta = $foi ? ' Conta do aluno criada e e-mail enviado para ele criar a senha.' : ' Conta do aluno criada. Para ele acessar, gere um link de nova senha em Administração.';
    }
    if ($aluno['id'] === $prof['id']) $falha('O aluno e o professor precisam ser pessoas diferentes.');
    // professor de escola que ainda não tinha perfil de professor passa a ter (para registrar as aulas e receber)
    q('INSERT IGNORE INTO professores (usuario_id, criado_em, atualizado_em) VALUES (?,?,?)', [$prof['id'], agora(), agora()]);
    $existe = um('SELECT id FROM particulares WHERE aluno_id = ? AND professor_id = ?', [$aluno['id'], $prof['id']]);
    if ($existe) {
        q('UPDATE particulares SET responsavel_nome = ?, responsavel_telefone = ?, ativo = 1 WHERE id = ?', [$respNome, $respTel, $existe['id']]);
    } else {
        q('INSERT INTO particulares (id, aluno_id, professor_id, responsavel_nome, responsavel_telefone, criado_em) VALUES (?,?,?,?,?,?)',
            [novo_id(), $aluno['id'], $prof['id'], $respNome, $respTel, agora()]);
    }
    auditar($admin['id'], null, 'particular.vinculo', 'Usuario', $aluno['id'], ['professor' => $prof['id']]);
    if ($acessoNovo) {
        // mostra login e senha para enviar ao responsável (mesma tela de "Criar acessos")
        $_SESSION['acessos_criados'] = ['pessoas' => [$acessoNovo], 'telefone' => $respTel,
            'contexto' => 'Aluno particular · professor ' . valor('SELECT nome FROM usuarios WHERE id = ?', [$prof['id']])];
        flash('ok', 'Aluno particular cadastrado e vinculado ao professor.');
        ir('acessos_criados');
    }
    voltar('ok', 'Aluno particular cadastrado.' . $msgConta, 'admin_particulares');
}

function acao_alternar_vinculo(): void
{
    exigir_admin();
    q('UPDATE particulares SET ativo = 1 - ativo WHERE id = ?', [post('vinculo_id')]);
    voltar('ok', 'Cadastro atualizado.', 'admin_particulares');
}

// ---------- Ações: professor ----------

function acao_registrar_chegada(): void
{
    $u = exigir_usuario();
    $v = um('SELECT * FROM particulares WHERE id = ? AND ativo = 1', [post('vinculo_id')]);
    if (!$v || ($v['professor_id'] !== $u['id'] && !eh_admin($u))) ir('particulares');
    if (valor("SELECT 1 FROM aulas_particulares WHERE particular_id = ? AND status = 'EM_ANDAMENTO'", [$v['id']])) {
        voltar('erro', 'Já existe uma aula em andamento com este aluno. Finalize-a antes.', 'particulares');
    }
    // Por padrão o horário é o do servidor, no momento do clique. Horário digitado fica marcado como "informado".
    $manual = 0;
    $chegada = agora();
    if (post('data') !== '' || post('horario') !== '') {
        $d = DateTime::createFromFormat('Y-m-d H:i', post('data') . ' ' . post('horario'));
        if (!$d || $d > new DateTime('+5 minutes')) voltar('erro', 'Informe uma data e um horário de chegada válidos (não no futuro).', 'particulares');
        $chegada = $d->format('Y-m-d H:i:00');
        $manual = 1;
    }
    $id = novo_id();
    q('INSERT INTO aulas_particulares (id, particular_id, aluno_id, professor_id, chegada, chegada_manual, criado_em) VALUES (?,?,?,?,?,?,?)',
        [$id, $v['id'], $v['aluno_id'], $v['professor_id'], $chegada, $manual, agora()]);
    auditar($u['id'], null, 'particular.chegada', 'AulaParticular', $id, ['manual' => $manual]);
    voltar('ok', 'Chegada registrada às ' . hora($chegada) . '. Ao terminar a aula, preencha o conteúdo e finalize.', 'particulares');
}

function acao_finalizar_aula_particular(): void
{
    $u = exigir_usuario();
    $a = aula_particular_do_professor($u, post('aula_id'));
    if (!$a || $a['status'] !== 'EM_ANDAMENTO') voltar('erro', 'Esta aula não está mais em andamento.', 'particulares');
    $conteudo = post('conteudo');
    if (mb_strlen($conteudo) < 10) voltar('erro', 'Descreva o conteúdo apresentado na aula (pelo menos uma frase).', 'particulares');
    if (mb_strlen($conteudo) > 5000 || mb_strlen(post('observacoes')) > 2000) voltar('erro', 'Texto muito longo.', 'particulares');
    q("UPDATE aulas_particulares SET saida = ?, conteudo = ?, observacoes = ?, status = 'AGUARDANDO' WHERE id = ? AND status = 'EM_ANDAMENTO'",
        [agora(), $conteudo, post('observacoes') ?: null, $a['id']]);
    $link = novo_link_confirmacao($a['id']);
    $_SESSION['link_confirmacao'][$a['id']] = $link;
    auditar($u['id'], null, 'particular.finalizada', 'AulaParticular', $a['id']);
    // Se o responsável tem e-mail cadastrado, o link vai também por e-mail.
    $resp = um('SELECT responsavel_email FROM usuarios WHERE id = ?', [$a['aluno_id']]);
    $det = carregar_aula_particular($a['id']);
    if ($det && !empty($resp['responsavel_email'])) {
        enviar_email($resp['responsavel_email'], 'Confirme a aula de ' . $det['aluno_nome'] . ' em ' . data_br($det['chegada']), mensagem_whatsapp($det, ''), 'Ver a aula e confirmar', $link);
    }
    voltar('ok', 'Aula finalizada. Agora envie o link de confirmação para o responsável.', 'particular_aula', ['id' => $a['id']]);
}

function acao_novo_link_particular(): void
{
    $u = exigir_usuario();
    $a = aula_particular_do_professor($u, post('aula_id'));
    if (!$a || $a['status'] !== 'AGUARDANDO') voltar('erro', 'Esta aula não está aguardando confirmação.', 'particulares');
    $_SESSION['link_confirmacao'][$a['id']] = novo_link_confirmacao($a['id']);
    voltar('ok', 'Novo link gerado. O link anterior deixou de funcionar.', 'particular_aula', ['id' => $a['id']]);
}

function acao_cancelar_aula_particular(): void
{
    $u = exigir_usuario();
    $a = aula_particular_do_professor($u, post('aula_id'));
    if (!$a || $a['status'] !== 'EM_ANDAMENTO') voltar('erro', 'Só é possível cancelar uma aula ainda em andamento.', 'particulares');
    q("DELETE FROM aulas_particulares WHERE id = ? AND status = 'EM_ANDAMENTO'", [$a['id']]);
    auditar($u['id'], null, 'particular.cancelada', 'AulaParticular', $a['id'], ['chegada' => $a['chegada']]);
    voltar('ok', 'Registro de chegada cancelado.', 'particulares');
}

// ---------- Ação pública: resposta do responsável ----------

function acao_responder_confirmacao(): void
{
    $token = post('t');
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) ir();
    $decisao = post('decisao') === 'CONFIRMADA' ? 'CONFIRMADA' : 'CONTESTADA';
    $nome = post('nome');
    $coment = post('comentario');
    if (mb_strlen($nome) < 2) voltar('erro', 'Informe o seu nome.', 'confirmar', ['t' => $token]);
    if ($decisao === 'CONTESTADA' && mb_strlen($coment) < 5) voltar('erro', 'Conte o que não confere, para a escola verificar.', 'confirmar', ['t' => $token]);
    $ok = q(
        "UPDATE aulas_particulares SET status = ?, resposta_nome = ?, resposta_comentario = ?, resposta_em = ?, resposta_ip = ?
         WHERE token_hash = ? AND status = 'AGUARDANDO'",
        [$decisao, mb_substr($nome, 0, 150), $coment ?: null, agora(), $_SERVER['REMOTE_ADDR'] ?? null, hash('sha256', $token)]
    )->rowCount();
    if (!$ok) voltar('erro', 'Esta aula já foi respondida ou o link não vale mais.', 'confirmar', ['t' => $token]);
    voltar('ok', $decisao === 'CONFIRMADA' ? 'Obrigado! A aula foi confirmada.' : 'Obrigado. Registramos que a aula não confere; a escola vai verificar.', 'confirmar', ['t' => $token]);
}
