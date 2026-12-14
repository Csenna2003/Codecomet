<?php
declare(strict_types=1);

// Autoavaliação anual do professor: ele se avalia em cada item, escreve o que fez de melhor,
// o que quer melhorar e as metas; a gestão lê, compara com os números da plataforma e escreve
// uma devolutiva. Uma por professor por ano.

/**
 * Questionário. Para mudar um texto, edite à vontade; para tirar uma pergunta, apague a linha.
 * O código (à esquerda) é o que fica guardado: não reutilize um código antigo para outra pergunta,
 * senão as respostas dos anos anteriores passam a valer para a pergunta nova.
 */
const AUTOAVALIACAO = [
    'horarios' => ['Pontualidade e cumprimento de horários', [
        'h_chegada' => 'Chego no horário combinado para as aulas.',
        'h_carga' => 'Cumpro a carga horária completa, sem encerrar as aulas antes do tempo.',
        'h_aviso' => 'Aviso faltas, atrasos e trocas de horário com antecedência.',
        'h_registro' => 'Registro a chegada e a saída das aulas particulares na hora certa.',
        'h_prazos' => 'Entrego planejamentos, correções e relatórios no prazo.',
    ]],
    'gestao' => ['Comunicação com a gestão da Adoro Robótica', [
        'g_resposta' => 'Respondo as mensagens e os e-mails da gestão em tempo razoável.',
        'g_problemas' => 'Informo problemas (materiais, alunos, escola) assim que percebo.',
        'g_reunioes' => 'Participo das reuniões e formações combinadas.',
        'g_feedback' => 'Recebo orientações e críticas com abertura e coloco em prática.',
    ]],
    'escola' => ['Comunicação com os gestores da escola', [
        'e_informa' => 'Mantenho a coordenação da escola informada sobre as turmas.',
        'e_regras' => 'Sigo as regras e a rotina da escola.',
        'e_respeito' => 'Trato direção, coordenação e funcionários com respeito e cordialidade.',
        'e_canais' => 'Resolvo os combinados com a escola pelos canais certos, sem expor problemas na frente dos alunos.',
    ]],
    'colegas' => ['Relação com os outros professores', [
        'c_compartilha' => 'Compartilho materiais, ideias e soluções com os colegas.',
        'c_ajuda' => 'Ajudo quando um colega precisa (substituição, dúvidas, montagem).',
        'c_respeito' => 'Mantenho uma comunicação respeitosa com a equipe.',
    ]],
    'alunos' => ['Cordialidade e relação com os alunos', [
        'a_cordial' => 'Trato todos os alunos com cordialidade, paciência e respeito.',
        'a_incentivo' => 'Incentivo os alunos e valorizo o esforço, não só o resultado.',
        'a_turma' => 'Mantenho a turma organizada e segura (materiais, ferramentas e comportamento).',
        'a_dificuldade' => 'Dou atenção especial a quem tem mais dificuldade.',
    ]],
    'familias' => ['Relação com as famílias', [
        'f_informa' => 'Mantenho os responsáveis informados sobre o progresso dos alunos.',
        'f_cordial' => 'Respondo os responsáveis com cordialidade e em tempo razoável.',
    ]],
    'aulas' => ['Aulas e desenvolvimento profissional', [
        'p_prepara' => 'Preparo as aulas com antecedência.',
        'p_correcao' => 'Corrijo os projetos dos alunos com comentários que ajudam a melhorar.',
        'p_aprende' => 'Busco aprender coisas novas (cursos, leituras, prática).',
        'p_materiais' => 'Cuido dos kits, ferramentas e materiais.',
    ]],
];

const ESCALA_AUTO = [1 => 'Raramente', 2 => 'Às vezes', 3 => 'Frequentemente', 4 => 'Quase sempre', 5 => 'Sempre'];
const ESCALA_GERAL = [1 => 'Insatisfatório', 2 => 'Regular', 3 => 'Bom', 4 => 'Muito bom', 5 => 'Excelente'];
const TEXTOS_AUTO = [
    'melhor' => 'O que eu fiz de melhor este ano',
    'melhorar' => 'O que eu quero melhorar',
    'metas' => 'Minhas metas para o próximo ano',
    'apoio' => 'O que a gestão pode fazer para me ajudar',
];
const TEXTO_AUTO_MAX = 3000;

/** Professor: tem perfil de professor ou é professor em alguma escola. */
function eh_professor(array $u): bool
{
    return eh_professor_cadastrado($u) || (bool) orgs_professor($u);
}

/** Todos os professores (perfil de professor ou membro PROFESSOR de escola), por nome. */
function professores_para_avaliar(): array
{
    return todos("SELECT u.id, u.nome, u.email FROM usuarios u
                  WHERE u.id IN (SELECT usuario_id FROM professores WHERE ativo = 1)
                     OR u.id IN (SELECT usuario_id FROM membros WHERE papel = 'PROFESSOR')
                  ORDER BY u.nome");
}

/** Ano em avaliação: o ano corrente, mas em janeiro ainda vale o ano que acabou de terminar. */
function ano_autoavaliacao(): int
{
    $ano = (int) date('Y');
    return (int) date('n') === 1 ? $ano - 1 : $ano;
}

function autoavaliacao(string $usuarioId, int $ano): ?array
{
    $a = um('SELECT * FROM autoavaliacoes WHERE usuario_id = ? AND ano = ?', [$usuarioId, $ano]);
    if ($a) {
        $a['respostas'] = json_decode((string) $a['respostas'], true) ?: [];
        $a['textos'] = json_decode((string) $a['textos'], true) ?: [];
    }
    return $a;
}

/** Média de cada bloco (sem contar "não se aplica") e a média de todos os itens. */
function medias_autoavaliacao(array $respostas): array
{
    $r = [];
    $todas = [];
    foreach (AUTOAVALIACAO as $bloco => [, $itens]) {
        $notas = [];
        foreach ($itens as $cod => $_) {
            $n = (int) ($respostas[$cod] ?? 0);
            if ($n >= 1 && $n <= 5) $notas[] = $n;
        }
        $r[$bloco] = $notas ? array_sum($notas) / count($notas) : null;
        $todas = array_merge($todas, $notas);
    }
    $r['_geral'] = $todas ? array_sum($todas) / count($todas) : null;
    return $r;
}

function media_br(?float $m): string
{
    return $m === null ? '—' : number_format($m, 1, ',', '');
}

/** O que a plataforma registrou do professor no ano: base para a conversa de devolutiva. */
function numeros_do_professor(string $id, int $ano): array
{
    $de = "$ano-01-01 00:00:00";
    $ate = "$ano-12-31 23:59:59";
    $aulas = todos("SELECT status, chegada_manual, TIMESTAMPDIFF(MINUTE, chegada, saida) AS minutos
                    FROM aulas_particulares WHERE professor_id = ? AND chegada BETWEEN ? AND ?", [$id, $de, $ate]);
    $validas = array_filter($aulas, fn($a) => $a['minutos'] !== null && (int) $a['minutos'] > 0 && (int) $a['minutos'] <= 480);
    $fechadas = array_filter($aulas, fn($a) => in_array($a['status'], ['CONFIRMADA', 'CONTESTADA', 'AGUARDANDO'], true));
    $confirmadas = count(array_filter($aulas, fn($a) => $a['status'] === 'CONFIRMADA'));
    // Primeira correção de cada entrega: quanto tempo o aluno esperou.
    $corr = um("SELECT COUNT(*) AS n, AVG(TIMESTAMPDIFF(HOUR, e.enviado_em, r.primeira)) AS horas
                FROM (SELECT entrega_id, MIN(criado_em) AS primeira FROM revisoes WHERE revisor_id = ? AND criado_em BETWEEN ? AND ? GROUP BY entrega_id) r
                JOIN entregas e ON e.id = r.entrega_id", [$id, $de, $ate]);
    return [
        'aulas' => count($aulas),
        'horas' => array_sum(array_map(fn($a) => (int) $a['minutos'], $validas)) / 60,
        'sem_saida' => count($aulas) - count($validas),
        'chegada_manual' => count(array_filter($aulas, fn($a) => (int) $a['chegada_manual'] === 1)),
        'confirmadas_pct' => $fechadas ? (int) round(100 * $confirmadas / count($fechadas)) : null,
        'contestadas' => count(array_filter($aulas, fn($a) => $a['status'] === 'CONTESTADA')),
        'alunos' => (int) valor('SELECT COUNT(DISTINCT aluno_id) FROM aulas_particulares WHERE professor_id = ? AND chegada BETWEEN ? AND ?', [$id, $de, $ate]),
        'correcoes' => (int) ($corr['n'] ?? 0),
        'dias_correcao' => ($corr['n'] ?? 0) ? round((float) $corr['horas'] / 24, 1) : null,
        'mensagens' => (int) valor("SELECT COUNT(*) FROM mensagens WHERE autor_tipo = 'PROFESSOR' AND autor_id = ? AND criado_em BETWEEN ? AND ?", [$id, $de, $ate]),
    ];
}

function acao_salvar_autoavaliacao(): void
{
    $u = exigir_usuario();
    if (!eh_professor($u)) ir('painel');
    $ano = ano_autoavaliacao();
    $atual = autoavaliacao($u['id'], $ano);
    if ($atual && $atual['status'] === 'ENVIADA') voltar('erro', 'Esta autoavaliação já foi enviada. Peça à gestão para reabrir se precisar mudar algo.', 'autoavaliacao');

    $resp = [];
    foreach (AUTOAVALIACAO as [, $itens]) {
        foreach ($itens as $cod => $_) {
            $v = post("r_$cod");
            if ($v === 'na') $resp[$cod] = 0;                       // não se aplica
            elseif (isset(ESCALA_AUTO[(int) $v])) $resp[$cod] = (int) $v;
        }
    }
    $textos = [];
    foreach (TEXTOS_AUTO as $k => $_) $textos[$k] = mb_substr(post("t_$k"), 0, TEXTO_AUTO_MAX);
    $geral = isset(ESCALA_GERAL[(int) post('nota_geral')]) ? (int) post('nota_geral') : null;
    $enviar = post('enviar') === '1';

    if ($enviar) {
        $faltam = 0;
        foreach (AUTOAVALIACAO as [, $itens]) foreach ($itens as $cod => $_) if (!isset($resp[$cod])) $faltam++;
        if ($faltam || !$geral || $textos['melhor'] === '' || $textos['melhorar'] === '') {
            $msg = $faltam ? "Faltam $faltam item(ns) para responder (use \"Não se aplica\" quando for o caso)." : '';
            if (!$geral) $msg .= ' Escolha a sua avaliação geral do ano.';
            if ($textos['melhor'] === '' || $textos['melhorar'] === '') $msg .= ' Escreva o que fez de melhor e o que quer melhorar.';
            $enviar = false;
            salvar_autoavaliacao($u['id'], $ano, $atual, $resp, $textos, $geral, false);
            voltar('erro', 'Rascunho salvo, mas ainda não enviado. ' . trim($msg), 'autoavaliacao');
        }
    }
    salvar_autoavaliacao($u['id'], $ano, $atual, $resp, $textos, $geral, $enviar);
    if ($enviar) {
        $link = url_absoluta('autoavaliacao', ['id' => $u['id'], 'ano' => $ano]);
        foreach (emails_admins() as $para) {
            enviar_email($para, "Autoavaliação $ano de {$u['nome']}",
                "{$u['nome']} enviou a autoavaliação de $ano. Leia, compare com os números da plataforma e escreva a sua devolutiva.",
                'Ler a autoavaliação', $link);
        }
        voltar('ok', 'Autoavaliação enviada para a gestão. Obrigado!', 'autoavaliacao');
    }
    voltar('ok', 'Rascunho salvo. Você pode continuar depois.', 'autoavaliacao');
}

function salvar_autoavaliacao(string $uid, int $ano, ?array $atual, array $resp, array $textos, ?int $geral, bool $enviar): void
{
    $dados = [json_encode($resp), json_encode($textos, JSON_UNESCAPED_UNICODE), $geral, $enviar ? 'ENVIADA' : 'RASCUNHO', $enviar ? agora() : null, agora()];
    if ($atual) {
        q('UPDATE autoavaliacoes SET respostas = ?, textos = ?, nota_geral = ?, status = ?, enviada_em = ?, atualizado_em = ? WHERE id = ?', [...$dados, $atual['id']]);
    } else {
        q('INSERT INTO autoavaliacoes (respostas, textos, nota_geral, status, enviada_em, atualizado_em, id, usuario_id, ano, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [...$dados, novo_id(), $uid, $ano, agora()]);
    }
}

function acao_devolutiva_autoavaliacao(): void
{
    $admin = exigir_admin();
    $a = um('SELECT a.*, u.nome, u.email FROM autoavaliacoes a JOIN usuarios u ON u.id = a.usuario_id WHERE a.id = ?', [post('id')]);
    if (!$a) ir('autoavaliacoes');
    $texto = mb_substr(post('devolutiva'), 0, TEXTO_AUTO_MAX);
    $nota = isset(ESCALA_GERAL[(int) post('nota_gestao')]) ? (int) post('nota_gestao') : null;
    $primeira = !$a['devolutiva_em'];
    q('UPDATE autoavaliacoes SET devolutiva = ?, nota_gestao = ?, devolutiva_por = ?, devolutiva_em = ? WHERE id = ?',
        [$texto, $nota, $admin['id'], agora(), $a['id']]);
    if ($primeira && $texto !== '' && post('avisar') === '1') {
        enviar_email($a['email'], "Devolutiva da sua autoavaliação de {$a['ano']}",
            "A gestão leu a sua autoavaliação de {$a['ano']} e escreveu uma devolutiva para você.",
            'Ler a devolutiva', url_absoluta('autoavaliacao', ['ano' => $a['ano']]));
    }
    voltar('ok', 'Devolutiva salva.', 'autoavaliacao', ['id' => $a['usuario_id'], 'ano' => $a['ano']]);
}

function acao_reabrir_autoavaliacao(): void
{
    exigir_admin();
    $a = um('SELECT * FROM autoavaliacoes WHERE id = ?', [post('id')]);
    if (!$a) ir('autoavaliacoes');
    if ((int) $a['ano'] !== ano_autoavaliacao()) voltar('erro', 'Só dá para reabrir a autoavaliação do ano atual.', 'autoavaliacao', ['id' => $a['usuario_id'], 'ano' => $a['ano']]);
    q("UPDATE autoavaliacoes SET status = 'RASCUNHO', enviada_em = NULL WHERE id = ?", [$a['id']]);
    voltar('ok', 'Autoavaliação reaberta: o professor pode corrigir e enviar de novo.', 'autoavaliacao', ['id' => $a['usuario_id'], 'ano' => $a['ano']]);
}
