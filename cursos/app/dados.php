<?php
// Painel de dados do administrador: acompanhamento de todos os cursos, escolas e aulas particulares.
// Tudo é calculado na hora a partir das tabelas da plataforma; os mesmos dados saem em planilhas (CSV).

const DADOS_PARADO_DIAS = 14;

/** Filtros vindos da URL: período, curso e segmento (todos, uma escola, venda direta ou particulares). */
function filtros_dados(): array
{
    $hoje = new DateTimeImmutable('today');
    $per = in_array(get('periodo'), ['30', '90', '365', 'tudo', 'outro'], true) ? get('periodo') : '90';
    $ate = $hoje;
    $de = match ($per) { '30' => $hoje->modify('-29 days'), '365' => $hoje->modify('-364 days'), 'tudo' => new DateTimeImmutable('2000-01-01'), default => $hoje->modify('-89 days') };
    if ($per === 'outro') {
        $d1 = DateTimeImmutable::createFromFormat('!Y-m-d', get('de')); $d2 = DateTimeImmutable::createFromFormat('!Y-m-d', get('ate'));
        if ($d1 && $d2 && $d1 <= $d2) { $de = $d1; $ate = $d2; } else $per = '90';
    }
    if ($per === 'tudo') {
        $prim = valor('SELECT MIN(inicio) FROM acessos');
        if ($prim) $de = new DateTimeImmutable(substr((string) $prim, 0, 10));
    }
    $curso = (string) get('curso');
    if ($curso !== '' && !valor('SELECT 1 FROM cursos WHERE id = ?', [$curso])) $curso = '';
    $seg = (string) get('seg');
    if (!preg_match('/^(|direta|particular|org:[a-z0-9]{20})$/', $seg) || (str_starts_with($seg, 'org:') && !valor('SELECT 1 FROM organizacoes WHERE id = ?', [substr($seg, 4)]))) $seg = '';
    return ['periodo' => $per, 'de' => $de->format('Y-m-d'), 'ate' => $ate->format('Y-m-d'),
            'de_dt' => $de->format('Y-m-d 00:00:00'), 'ate_dt' => $ate->format('Y-m-d 23:59:59'), 'curso' => $curso, 'seg' => $seg];
}

/** Condição SQL sobre acessos (alias ac) para curso e segmento. */
function filtro_acessos(array $f): array
{
    $w = ["ac.status = 'ATIVO'"]; $p = [];
    if ($f['curso'] !== '') { $w[] = 'ac.curso_id = ?'; $p[] = $f['curso']; }
    if ($f['seg'] === 'direta') $w[] = 'ac.org_id IS NULL';
    elseif ($f['seg'] === 'particular') $w[] = 'ac.usuario_id IN (SELECT aluno_id FROM particulares)';
    elseif (str_starts_with($f['seg'], 'org:')) { $w[] = 'ac.org_id = ?'; $p[] = substr($f['seg'], 4); }
    return [implode(' AND ', $w), $p];
}

function no_periodo(?string $data, array $f): bool
{
    return $data !== null && $data >= $f['de_dt'] && $data <= $f['ate_dt'];
}

/**
 * Uma linha por aluno × curso com todos os números de acompanhamento, mais os eventos datados
 * (aulas concluídas, entregas, certificados) para as séries no tempo.
 */
function base_dados(array $f): array
{
    [$w, $p] = filtro_acessos($f);
    $pares = todos(
        "SELECT ac.usuario_id, ac.curso_id, ac.org_id, ac.origem, ac.inicio, u.nome, u.email, c.titulo AS curso, o.nome AS escola
         FROM acessos ac JOIN usuarios u ON u.id = ac.usuario_id JOIN cursos c ON c.id = ac.curso_id
         LEFT JOIN organizacoes o ON o.id = ac.org_id WHERE $w ORDER BY c.titulo, u.nome", $p);
    $cursos = array_values(array_unique(array_column($pares, 'curso_id')));
    $usuarios = array_values(array_unique(array_column($pares, 'usuario_id')));
    $estrutura = []; $exDoCurso = []; $notaMax = [];
    if ($cursos) {
        foreach (todos('SELECT a.id, m.curso_id, a.obrigatoria FROM aulas a JOIN modulos m ON m.id = a.modulo_id WHERE m.curso_id IN (' . marcas($cursos) . ')', $cursos) as $r) {
            $estrutura[$r['curso_id']]['aulas'][$r['id']] = (int) $r['obrigatoria'];
        }
        foreach (todos('SELECT x.id, x.nota_maxima, m.curso_id FROM exercicios x JOIN aulas a ON a.id = x.aula_id JOIN modulos m ON m.id = a.modulo_id WHERE m.curso_id IN (' . marcas($cursos) . ')', $cursos) as $r) {
            $exDoCurso[$r['id']] = $r['curso_id']; $notaMax[$r['id']] = max(1, (int) $r['nota_maxima']);
            $estrutura[$r['curso_id']]['exercicios'][] = $r['id'];
        }
    }
    $aulaCurso = [];
    foreach ($estrutura as $cid => $e) foreach (array_keys($e['aulas'] ?? []) as $aid) $aulaCurso[$aid] = $cid;

    $prog = []; $entregas = []; $certs = []; $eventos = [];
    if ($usuarios && $aulaCurso) {
        $u = marcas($usuarios);
        foreach (todos("SELECT usuario_id, aula_id, concluido_em FROM progresso WHERE usuario_id IN ($u)", $usuarios) as $r) {
            if (!isset($aulaCurso[$r['aula_id']])) continue;
            $prog[$r['usuario_id']][$aulaCurso[$r['aula_id']]][$r['aula_id']] = $r['concluido_em'];
            $eventos[] = ['tipo' => 'aula_concluida', 'data' => $r['concluido_em'], 'usuario_id' => $r['usuario_id'], 'curso_id' => $aulaCurso[$r['aula_id']], 'detalhe' => ''];
        }
        if ($exDoCurso) {
            foreach (todos("SELECT usuario_id, exercicio_id, tentativa, status, nota, enviado_em, revisado_em FROM entregas WHERE usuario_id IN ($u) ORDER BY tentativa", $usuarios) as $r) {
                if (!isset($exDoCurso[$r['exercicio_id']])) continue;
                $cid = $exDoCurso[$r['exercicio_id']];
                $entregas[$r['usuario_id']][$cid][$r['exercicio_id']] = $r; // fica a última tentativa
                $eventos[] = ['tipo' => 'entrega_enviada', 'data' => $r['enviado_em'], 'usuario_id' => $r['usuario_id'], 'curso_id' => $cid, 'detalhe' => 'tentativa ' . $r['tentativa']];
                if ($r['revisado_em']) $eventos[] = ['tipo' => $r['status'] === 'APROVADA' ? 'entrega_aprovada' : 'entrega_ajuste', 'data' => $r['revisado_em'], 'usuario_id' => $r['usuario_id'], 'curso_id' => $cid, 'detalhe' => $r['nota'] !== null ? 'nota ' . $r['nota'] . ' de ' . $notaMax[$r['exercicio_id']] : ''];
            }
        }
        foreach (todos("SELECT usuario_id, curso_id, codigo, emitido_em FROM certificados WHERE usuario_id IN ($u)", $usuarios) as $r) {
            $certs[$r['usuario_id']][$r['curso_id']] = $r;
            if (isset($estrutura[$r['curso_id']])) $eventos[] = ['tipo' => 'certificado', 'data' => $r['emitido_em'], 'usuario_id' => $r['usuario_id'], 'curso_id' => $r['curso_id'], 'detalhe' => $r['codigo']];
        }
    }
    $turmas = [];
    if ($usuarios) foreach (todos('SELECT ta.usuario_id, t.nome FROM turma_alunos ta JOIN turmas t ON t.id = ta.turma_id WHERE ta.usuario_id IN (' . marcas($usuarios) . ')', $usuarios) as $r) $turmas[$r['usuario_id']][] = $r['nome'];
    $particulares = $usuarios ? array_flip(array_column(todos('SELECT DISTINCT aluno_id FROM particulares WHERE aluno_id IN (' . marcas($usuarios) . ')', $usuarios), 'aluno_id')) : [];

    $limiteParado = date('Y-m-d H:i:s', time() - DADOS_PARADO_DIAS * 86400);
    $linhas = [];
    foreach ($pares as $par) {
        $uid = $par['usuario_id']; $cid = $par['curso_id'];
        $obrig = array_keys(array_filter($estrutura[$cid]['aulas'] ?? [], fn($o) => $o === 1));
        $feitasDatas = $prog[$uid][$cid] ?? [];
        $feitas = count(array_intersect($obrig, array_keys($feitasDatas)));
        $ents = $entregas[$uid][$cid] ?? [];
        $notas = [];
        foreach ($ents as $exId => $e) if ($e['nota'] !== null && $e['status'] !== 'ENVIADA') $notas[] = $e['nota'] / $notaMax[$exId] * 10;
        $datas = array_merge(array_values($feitasDatas), array_column($ents, 'enviado_em'));
        $ultima = $datas ? max($datas) : null;
        $cert = $certs[$uid][$cid] ?? null;
        $pct = $cert ? 100 : ($obrig ? (int) round($feitas / count($obrig) * 100) : 0);
        $noPer = count(array_filter($feitasDatas, fn($d) => no_periodo($d, $f)));
        $linhas[] = $par + [
            'login' => login_de($par['email']), 'turmas' => implode(', ', $turmas[$uid] ?? []), 'particular' => isset($particulares[$uid]),
            'aulas_total' => count($obrig), 'aulas_feitas' => $feitas, 'pct' => $pct, 'aulas_no_periodo' => $noPer,
            'exercicios' => count($estrutura[$cid]['exercicios'] ?? []), 'entregues' => count($ents),
            'aprovadas' => count(array_filter($ents, fn($e) => $e['status'] === 'APROVADA')),
            'aguardando' => count(array_filter($ents, fn($e) => $e['status'] === 'ENVIADA')),
            'nota' => $notas ? array_sum($notas) / count($notas) : null, 'ultima' => $ultima,
            'ativo_no_periodo' => $noPer > 0 || (bool) array_filter($ents, fn($e) => no_periodo($e['enviado_em'], $f)),
            'certificado' => $cert['codigo'] ?? null, 'certificado_em' => $cert['emitido_em'] ?? null,
            'situacao' => $cert ? 'Certificado' : (!$ultima ? 'Não começou' : ($ultima < $limiteParado ? 'Parado' : 'Em dia')),
        ];
    }
    return ['linhas' => $linhas, 'eventos' => $eventos];
}

/** Aulas particulares do período (o filtro de escola não se aplica a elas). */
function particulares_dados(array $f): array
{
    if (str_starts_with($f['seg'], 'org:') || $f['seg'] === 'direta' || $f['curso'] !== '') return [];
    $r = todos(
        "SELECT ap.*, pa.nome AS professor, al.nome AS aluno, p.responsavel_nome,
                TIMESTAMPDIFF(MINUTE, ap.chegada, ap.saida) AS minutos
         FROM aulas_particulares ap JOIN particulares p ON p.id = ap.particular_id
         JOIN usuarios pa ON pa.id = ap.professor_id JOIN usuarios al ON al.id = ap.aluno_id
         WHERE ap.chegada BETWEEN ? AND ? ORDER BY ap.chegada", [$f['de_dt'], $f['ate_dt']]);
    // Saída esquecida (aula "aberta" por dias) não pode inflar as horas: acima de 8 h não conta.
    foreach ($r as &$a) {
        $a['horario_valido'] = $a['minutos'] !== null && (int) $a['minutos'] > 0 && (int) $a['minutos'] <= 480;
        if (!$a['horario_valido']) $a['minutos'] = null;
    }
    return $r;
}

/** Vendas pagas no período (só existem na venda direta). */
function vendas_dados(array $f): array
{
    if (str_starts_with($f['seg'], 'org:')) return [];
    $w = "pe.status = 'PAGO' AND pe.pago_em BETWEEN ? AND ?"; $p = [$f['de_dt'], $f['ate_dt']];
    if ($f['curso'] !== '') { $w .= ' AND pe.curso_id = ?'; $p[] = $f['curso']; }
    if ($f['seg'] === 'particular') $w .= ' AND pe.usuario_id IN (SELECT aluno_id FROM particulares)';
    return todos("SELECT pe.*, u.nome AS aluno, u.email, c.titulo AS curso FROM pedidos pe JOIN usuarios u ON u.id = pe.usuario_id JOIN cursos c ON c.id = pe.curso_id WHERE $w ORDER BY pe.pago_em", $p);
}

/** Agrupa eventos por semana (períodos curtos) ou por mês. Devolve [rótulo => valor] com todos os intervalos. */
function serie_tempo(array $datas, array $f): array
{
    $de = new DateTimeImmutable($f['de']); $ate = new DateTimeImmutable($f['ate']);
    $porMes = $de->diff($ate)->days > 120;
    $chave = function (DateTimeImmutable $d) use ($porMes) { return $porMes ? $d->format('Y-m') : $d->modify('monday this week')->format('Y-m-d'); };
    $serie = [];
    for ($d = $porMes ? $de->modify('first day of this month') : $de->modify('monday this week'); $d <= $ate; $d = $d->modify($porMes ? '+1 month' : '+7 days')) $serie[$chave($d)] = 0;
    foreach ($datas as $dt) {
        if ($dt < $f['de_dt'] || $dt > $f['ate_dt']) continue;
        $k = $chave(new DateTimeImmutable(substr($dt, 0, 10)));
        if (isset($serie[$k])) $serie[$k]++;
    }
    $meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $r = [];
    foreach ($serie as $k => $v) {
        $rot = $porMes ? $meses[(int) substr($k, 5, 2) - 1] . '/' . substr($k, 2, 2) : substr($k, 8, 2) . '/' . substr($k, 5, 2);
        $r[] = ['rotulo' => $rot, 'valor' => $v, 'dica' => ($porMes ? 'Mês ' : 'Semana de ') . $rot];
    }
    return ['pontos' => $r, 'por_mes' => $porMes];
}

/** Planilha CSV (abre direto no Excel e no Google Planilhas). */
function enviar_csv(string $nome, array $cabecalho, array $linhas): void
{
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $cabecalho, ';');
    foreach ($linhas as $l) fputcsv($out, array_map(fn($v) => is_float($v) ? str_replace('.', ',', (string) round($v, 2)) : $v, $l), ';');
    exit;
}

function data_hora_br(?string $d): string
{
    return $d ? date('d/m/Y H:i', strtotime($d)) : '';
}
