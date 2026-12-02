<?php
declare(strict_types=1);

// Conversa das aulas particulares: uma por aluno particular, com professor, aluno e responsável.
// A administração vê todas. O responsável entra por um link secreto (sem senha), enviado pelo WhatsApp.

const ROTULO_AUTOR = ['PROFESSOR' => 'Professor(a)', 'ALUNO' => 'Aluno(a)', 'RESPONSAVEL' => 'Responsável', 'ADMIN' => 'Administração'];
const MSG_MAX = 2000;

function vinculo_conversa(string $id): ?array
{
    return um('SELECT p.*, al.nome AS aluno_nome, al.email AS aluno_email, al.responsavel_email, pr.nome AS professor_nome, pr.email AS professor_email
               FROM particulares p JOIN usuarios al ON al.id = p.aluno_id JOIN usuarios pr ON pr.id = p.professor_id WHERE p.id = ?', [$id]);
}

/** Papel do usuário logado nesta conversa (ou null se não participa). */
function papel_conversa(?array $u, array $v): ?string
{
    if (!$u) return null;
    if ($u['id'] === $v['professor_id']) return 'PROFESSOR';
    if ($u['id'] === $v['aluno_id']) return 'ALUNO';
    if (eh_admin($u)) return 'ADMIN';
    return null;
}

/** Vínculo pelo link do responsável. */
function vinculo_por_token(string $t): ?array
{
    if (!preg_match('/^[0-9a-f]{40}$/', $t)) return null;
    $id = valor('SELECT particular_id FROM conversa_links WHERE token = ?', [$t]);
    return $id ? vinculo_conversa((string) $id) : null;
}

/** Link da conversa para o responsável (o mesmo enquanto não for trocado). */
function link_conversa_responsavel(string $particularId, bool $novo = false): string
{
    $t = $novo ? null : valor('SELECT token FROM conversa_links WHERE particular_id = ?', [$particularId]);
    if (!$t) {
        $t = bin2hex(random_bytes(20));
        q('REPLACE INTO conversa_links (particular_id, token, criado_em) VALUES (?,?,?)', [$particularId, $t, agora()]);
    }
    return url_absoluta('conversa', ['t' => $t]);
}

function leitor_chave(?array $u): string
{
    return $u ? 'u:' . $u['id'] : 'resp';
}

function marcar_lida(string $particularId, string $leitor): void
{
    q('INSERT INTO conversa_leituras (particular_id, leitor, lida_ate) VALUES (?,?,?) ON DUPLICATE KEY UPDATE lida_ate = VALUES(lida_ate)',
        [$particularId, $leitor, agora()]);
}

/** Conversas que o usuário vê, com o número de mensagens não lidas. */
function conversas_do_usuario(array $u): array
{
    $w = eh_admin($u) ? '1=1' : '(p.professor_id = ? OR p.aluno_id = ?)';
    $p = eh_admin($u) ? [] : [$u['id'], $u['id']];
    return todos(
        "SELECT p.id, p.ativo, p.responsavel_nome, al.nome AS aluno_nome, pr.nome AS professor_nome,
                (SELECT MAX(m.criado_em) FROM mensagens m WHERE m.particular_id = p.id) AS ultima,
                (SELECT COUNT(*) FROM mensagens m WHERE m.particular_id = p.id AND m.denunciada_em IS NOT NULL) AS denuncias,
                (SELECT COUNT(*) FROM mensagens m WHERE m.particular_id = p.id AND (m.autor_id IS NULL OR m.autor_id <> ?)
                   AND m.criado_em > COALESCE((SELECT l.lida_ate FROM conversa_leituras l WHERE l.particular_id = p.id AND l.leitor = ?), '1970-01-01')) AS nao_lidas
         FROM particulares p JOIN usuarios al ON al.id = p.aluno_id JOIN usuarios pr ON pr.id = p.professor_id
         WHERE $w ORDER BY ultima IS NULL, ultima DESC, al.nome",
        array_merge([$u['id'], 'u:' . $u['id']], $p));
}

/** Total de não lidas para o menu (professor e aluno; para o admin, as denúncias). */
function mensagens_no_menu(array $u): ?int
{
    if (eh_admin($u)) return (int) valor('SELECT COUNT(*) FROM mensagens WHERE denunciada_em IS NOT NULL AND denuncia_vista = 0');
    if (!valor('SELECT 1 FROM particulares WHERE professor_id = ? OR aluno_id = ? LIMIT 1', [$u['id'], $u['id']])) return null;
    return (int) valor(
        "SELECT COUNT(*) FROM mensagens m JOIN particulares p ON p.id = m.particular_id
         WHERE (p.professor_id = ? OR p.aluno_id = ?) AND (m.autor_id IS NULL OR m.autor_id <> ?)
           AND m.criado_em > COALESCE((SELECT l.lida_ate FROM conversa_leituras l WHERE l.particular_id = p.id AND l.leitor = ?), '1970-01-01')",
        [$u['id'], $u['id'], $u['id'], 'u:' . $u['id']]);
}

function mensagens_da_conversa(string $particularId, int $depois = 0): array
{
    return todos('SELECT * FROM mensagens WHERE particular_id = ? AND id > ? ORDER BY id DESC LIMIT 200', [$particularId, $depois]);
}

/** Uma mensagem em HTML. $eu: [tipo, autor_id] de quem está vendo. */
function html_mensagem(array $m, array $eu, string $sufixoFoto, bool $podeDenunciar): string
{
    $minha = $m['autor_tipo'] === $eu[0] && ($m['autor_id'] ?? null) === $eu[1];
    $h = '<li class="msg ' . ($minha ? 'minha' : '') . ($m['autor_tipo'] === 'ADMIN' ? ' adm' : '') . '" data-id="' . (int) $m['id'] . '">'
        . '<p class="msg-autor"><strong>' . e($m['autor_nome']) . '</strong> · ' . e(ROTULO_AUTOR[$m['autor_tipo']]) . ' · <time>' . e(date('d/m H:i', strtotime($m['criado_em']))) . '</time></p>';
    if ($m['arquivo']) {
        $src = 'index.php?r=foto_mensagem&id=' . (int) $m['id'] . $sufixoFoto;
        $h .= '<a href="' . e($src) . '" target="_blank" rel="noopener"><img class="msg-foto" src="' . e($src) . '" alt="Foto enviada" loading="lazy"></a>';
    }
    if ($m['texto'] !== null && $m['texto'] !== '') $h .= '<p class="msg-texto">' . nl2br(e($m['texto']), false) . '</p>';
    if ($m['denunciada_em']) $h .= '<p class="pequeno msg-denuncia">⚑ Mensagem denunciada para a administração</p>';
    elseif ($podeDenunciar && !$minha && $m['autor_tipo'] !== 'ADMIN') $h .= '<button type="button" class="link pequeno" data-denunciar="' . (int) $m['id'] . '">Denunciar</button>';
    return $h . '</li>';
}

/** Envia aviso por e-mail para quem ainda não viu (no máximo um aviso até a pessoa abrir a conversa). */
function avisar_nova_mensagem(array $v, string $autorTipo): void
{
    $destinos = [];
    if ($autorTipo !== 'PROFESSOR' && tem_email_real($v['professor_email'])) $destinos['u:' . $v['professor_id']] = [$v['professor_email'], url_absoluta('conversa', ['id' => $v['id']])];
    if ($autorTipo !== 'ALUNO' && tem_email_real($v['aluno_email'])) $destinos['u:' . $v['aluno_id']] = [$v['aluno_email'], url_absoluta('conversa', ['id' => $v['id']])];
    if ($autorTipo !== 'RESPONSAVEL' && $v['responsavel_email'] && filter_var($v['responsavel_email'], FILTER_VALIDATE_EMAIL)) $destinos['resp'] = [$v['responsavel_email'], link_conversa_responsavel($v['id'])];
    foreach ($destinos as $leitor => [$email, $link]) {
        $l = um('SELECT lida_ate, avisado_em FROM conversa_leituras WHERE particular_id = ? AND leitor = ?', [$v['id'], $leitor]);
        if ($l && $l['avisado_em'] && (!$l['lida_ate'] || $l['avisado_em'] > $l['lida_ate'])) continue; // já avisado e ainda não leu
        enviar_email($email, 'Nova mensagem na conversa de ' . $v['aluno_nome'],
            "Há uma mensagem nova na conversa das aulas particulares de {$v['aluno_nome']} com {$v['professor_nome']}.",
            'Abrir a conversa', $link);
        q('INSERT INTO conversa_leituras (particular_id, leitor, lida_ate, avisado_em) VALUES (?,?,NULL,?) ON DUPLICATE KEY UPDATE avisado_em = VALUES(avisado_em)',
            [$v['id'], $leitor, agora()]);
    }
}

/** Quem está enviando: [vínculo, tipo, autor_id, nome, chave do leitor, sufixo da foto]. */
function remetente_conversa(): array
{
    $t = post('t');
    if ($t !== '') {
        $v = vinculo_por_token($t);
        if (!$v) voltar('erro', 'Este link de conversa não vale mais. Peça ao professor um link novo.', 'inicio');
        return [$v, 'RESPONSAVEL', null, $v['responsavel_nome'], 'resp', '&t=' . $t, ['t' => $t]];
    }
    $u = exigir_usuario();
    $v = vinculo_conversa(post('particular_id'));
    $papel = $v ? papel_conversa($u, $v) : null;
    if (!$papel) ir('painel');
    return [$v, $papel, $u['id'], $u['nome'], 'u:' . $u['id'], '', ['id' => $v['id']]];
}

function acao_enviar_mensagem(): void
{
    [$v, $tipo, $autorId, $nome, $leitor, , $volta] = remetente_conversa();
    $f = fn(string $m) => voltar('erro', $m, 'conversa', $volta);
    if (!$v['ativo'] && $tipo !== 'ADMIN') $f('Esta conversa foi encerrada porque as aulas particulares terminaram.');
    $texto = trim(str_replace("\r", '', (string) ($_POST['texto'] ?? '')));
    if (mb_strlen($texto) > MSG_MAX) $f('Mensagem longa demais (máximo de ' . MSG_MAX . ' caracteres).');
    $foto = $_FILES['foto'] ?? null;
    $temFoto = $foto && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($texto === '' && !$temFoto) $f('Escreva uma mensagem ou escolha uma foto.');
    // evita enxurrada: até 20 mensagens a cada 10 minutos por pessoa
    $chaveAutor = $autorId ?? 'resp';
    if ((int) valor("SELECT COUNT(*) FROM mensagens WHERE particular_id = ? AND COALESCE(autor_id, 'resp') = ? AND criado_em > ?",
        [$v['id'], $chaveAutor, date('Y-m-d H:i:s', time() - 600)]) >= 20) $f('Muitas mensagens seguidas. Espere alguns minutos.');
    $arquivo = null;
    if ($temFoto) {
        $_FILES['arquivos'] = ['name' => [$foto['name']], 'type' => [$foto['type']], 'tmp_name' => [$foto['tmp_name']], 'error' => [$foto['error']], 'size' => [$foto['size']]];
        $itens = receber_arquivos('arquivos');
        if (is_string($itens)) $f($itens);
        if (!$itens || !isset(ARQ_IMAGENS[$itens[0]['ext']])) $f('Na conversa dá para enviar só fotos (JPG, PNG ou WEBP).');
        $it = $itens[0]; $base = 'msg-' . novo_id(); $pasta = pasta_arquivos();
        if (reduzir_imagem($it['tmp'], "$pasta/$base.jpg", $it['mime'])) $arquivo = "$base.jpg";
        elseif (move_uploaded_file($it['tmp'], "$pasta/$base.{$it['ext']}")) $arquivo = "$base.{$it['ext']}";
        else $f('Não foi possível guardar a foto. Tente de novo.');
    }
    q('INSERT INTO mensagens (particular_id, autor_tipo, autor_id, autor_nome, texto, arquivo, criado_em) VALUES (?,?,?,?,?,?,?)',
        [$v['id'], $tipo, $autorId, mb_substr($nome, 0, 150), $texto !== '' ? $texto : null, $arquivo, agora()]);
    marcar_lida($v['id'], $leitor);
    avisar_nova_mensagem($v, $tipo);
    ir('conversa', $volta);
}

function acao_denunciar_mensagem(): void
{
    [$v, $tipo, $autorId, $nome, , , $volta] = remetente_conversa();
    $m = um('SELECT * FROM mensagens WHERE id = ? AND particular_id = ?', [(int) post('mensagem_id'), $v['id']]);
    if (!$m) ir('conversa', $volta);
    $motivo = mb_substr(post('motivo'), 0, 255);
    q('UPDATE mensagens SET denunciada_em = ?, denuncia_motivo = ?, denuncia_por = ?, denuncia_vista = 0 WHERE id = ? AND denunciada_em IS NULL',
        [agora(), $motivo ?: null, mb_substr($nome . ' (' . ROTULO_AUTOR[$tipo] . ')', 0, 150), $m['id']]);
    foreach (todos('SELECT email FROM usuarios WHERE admin = 1') as $a) {
        if (tem_email_real($a['email'])) enviar_email($a['email'], 'Mensagem denunciada na conversa de ' . $v['aluno_nome'],
            "$nome (" . ROTULO_AUTOR[$tipo] . ") denunciou uma mensagem de {$m['autor_nome']} na conversa de {$v['aluno_nome']} com {$v['professor_nome']}."
            . ($motivo ? "\n\nMotivo: $motivo" : ''), 'Ver a conversa', url_absoluta('conversa', ['id' => $v['id']]));
    }
    auditar($autorId, null, 'mensagem.denunciada', 'Mensagem', (string) $m['id'], ['particular' => $v['id']]);
    voltar('ok', 'Mensagem denunciada. A administração foi avisada.', 'conversa', $volta);
}

/** Professor ou administração troca o link do responsável (o antigo para de funcionar). */
function acao_novo_link_conversa(): void
{
    $u = exigir_usuario();
    $v = vinculo_conversa(post('particular_id'));
    if (!$v || !in_array(papel_conversa($u, $v), ['PROFESSOR', 'ADMIN'], true)) ir('painel');
    link_conversa_responsavel($v['id'], true);
    voltar('ok', 'Link novo criado. O link antigo do responsável parou de funcionar; envie o novo pelo WhatsApp.', 'conversa', ['id' => $v['id']]);
}

function acao_marcar_denuncias_vistas(): void
{
    exigir_admin();
    $v = vinculo_conversa(post('particular_id'));
    if ($v) q('UPDATE mensagens SET denuncia_vista = 1 WHERE particular_id = ? AND denunciada_em IS NOT NULL', [$v['id']]);
    voltar('ok', 'Denúncias marcadas como vistas.', 'conversa', ['id' => $v['id'] ?? '']);
}
