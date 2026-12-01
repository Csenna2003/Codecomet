<?php
exigir_admin();
$f = filtros_dados();
$b = base_dados($f);
$linhas = $b['linhas'];
$part = particulares_dados($f);
$vendas = vendas_dados($f);
$nomeCurso = array_column(todos('SELECT id, titulo FROM cursos ORDER BY titulo'), 'titulo', 'id');
$escolas = todos('SELECT id, nome FROM organizacoes ORDER BY nome');
$cursoDe = function (string $id) use ($nomeCurso) { return $nomeCurso[$id] ?? ''; };
$aluno = array_column(array_map(fn($l) => ['id' => $l['usuario_id'], 'nome' => $l['nome']], $linhas), 'nome', 'id');
$sufixo = $f['de'] . '_a_' . $f['ate'];
$params = ['periodo' => $f['periodo'], 'de' => $f['de'], 'ate' => $f['ate'], 'curso' => $f['curso'], 'seg' => $f['seg']];

// ---------- Planilhas para análise ----------
$csv = get('csv');
if ($csv === 'alunos') {
    enviar_csv("alunos-cursos_$sufixo.csv",
        ['Aluno', 'Login', 'Curso', 'Escola', 'Turma', 'Aluno particular', 'Origem do acesso', 'Início', 'Aulas obrigatórias', 'Aulas concluídas', 'Progresso (%)',
         'Aulas concluídas no período', 'Projetos do curso', 'Projetos entregues', 'Projetos aprovados', 'Aguardando correção', 'Nota média (0-10)', 'Última atividade', 'Situação', 'Certificado', 'Certificado em'],
        array_map(fn($l) => [$l['nome'], $l['login'], $l['curso'], $l['escola'] ?? '', $l['turmas'], $l['particular'] ? 'sim' : 'não', $l['origem'], data_hora_br($l['inicio']),
            $l['aulas_total'], $l['aulas_feitas'], $l['pct'], $l['aulas_no_periodo'], $l['exercicios'], $l['entregues'], $l['aprovadas'], $l['aguardando'],
            $l['nota'] === null ? '' : round($l['nota'], 1), data_hora_br($l['ultima']), $l['situacao'], $l['certificado'] ?? '', data_hora_br($l['certificado_em'])], $linhas));
}
if ($csv === 'atividades') {
    $rot = ['aula_concluida' => 'Aula concluída', 'entrega_enviada' => 'Projeto enviado', 'entrega_aprovada' => 'Projeto aprovado', 'entrega_ajuste' => 'Ajuste pedido', 'certificado' => 'Certificado'];
    $ev = array_filter($b['eventos'], fn($e) => no_periodo($e['data'], $f));
    usort($ev, fn($a, $c) => strcmp($a['data'], $c['data']));
    $escolaDe = [];
    foreach ($linhas as $l) $escolaDe[$l['usuario_id'] . $l['curso_id']] = $l['escola'] ?? '';
    $saida = array_map(fn($e) => [data_hora_br($e['data']), $rot[$e['tipo']], $aluno[$e['usuario_id']] ?? '', $cursoDe($e['curso_id']), $escolaDe[$e['usuario_id'] . $e['curso_id']] ?? '', $e['detalhe']], $ev);
    foreach ($part as $p) $saida[] = [data_hora_br($p['chegada']), 'Aula particular', $p['aluno'], '', '', 'professor ' . $p['professor'] . ' · ' . strtolower(ROTULO_PARTICULAR[$p['status']] ?? $p['status'])];
    usort($saida, fn($a, $c) => strcmp(implode('', array_reverse(explode('/', substr($a[0], 0, 10)))) . substr($a[0], 11), implode('', array_reverse(explode('/', substr($c[0], 0, 10)))) . substr($c[0], 11)));
    enviar_csv("atividades_$sufixo.csv", ['Data e hora', 'Tipo', 'Aluno', 'Curso', 'Escola', 'Detalhe'], $saida);
}
if ($csv === 'particulares') {
    enviar_csv("aulas-particulares_$sufixo.csv", ['Data', 'Chegada', 'Saída', 'Duração (min)', 'Professor', 'Aluno', 'Responsável', 'Situação', 'Conteúdo', 'Observações', 'Resposta do responsável'],
        array_map(fn($p) => [date('d/m/Y', strtotime($p['chegada'])), date('H:i', strtotime($p['chegada'])), $p['saida'] ? date('H:i', strtotime($p['saida'])) : '', $p['minutos'] ?? '',
            $p['professor'], $p['aluno'], $p['responsavel_nome'], ROTULO_PARTICULAR[$p['status']] ?? $p['status'], $p['conteudo'] ?? '', $p['observacoes'] ?? '', $p['resposta_comentario'] ?? ''], $part));
}
if ($csv === 'vendas') {
    enviar_csv("vendas_$sufixo.csv", ['Pago em', 'Aluno', 'Login', 'Curso', 'Valor (R$)', 'Referência'],
        array_map(fn($v) => [data_hora_br($v['pago_em']), $v['aluno'], login_de($v['email']), $v['curso'], $v['valor_centavos'] / 100, $v['referencia'] ?? ''], $vendas));
}

// ---------- Números ----------
$alunosUnicos = count(array_unique(array_column($linhas, 'usuario_id')));
$ativos = count(array_unique(array_column(array_filter($linhas, fn($l) => $l['ativo_no_periodo']), 'usuario_id')));
$novas = count(array_filter($linhas, fn($l) => no_periodo($l['inicio'], $f)));
$evPer = array_values(array_filter($b['eventos'], fn($e) => no_periodo($e['data'], $f)));
$conta = fn($tipo) => count(array_filter($evPer, fn($e) => $e['tipo'] === $tipo));
$notasPer = array_filter(array_column($linhas, 'nota'), fn($n) => $n !== null);
$receita = array_sum(array_column($vendas, 'valor_centavos'));
$partFeitas = array_filter($part, fn($p) => $p['status'] !== 'EM_ANDAMENTO');
$horas = array_sum(array_map(fn($p) => (int) ($p['minutos'] ?? 0), $partFeitas)) / 60;
$confirmadas = count(array_filter($part, fn($p) => $p['status'] === 'CONFIRMADA'));
$respondidas = count(array_filter($part, fn($p) => in_array($p['status'], ['CONFIRMADA', 'CONTESTADA'], true)));
$atencao = array_filter($linhas, fn($l) => in_array($l['situacao'], ['Parado', 'Não começou'], true));

// séries no tempo
$sAulas = serie_tempo(array_column(array_filter($evPer, fn($e) => $e['tipo'] === 'aula_concluida'), 'data'), $f);
$sEntregas = serie_tempo(array_column(array_filter($evPer, fn($e) => $e['tipo'] === 'entrega_enviada'), 'data'), $f);
$origens = ['LICENCA_ESCOLA' => 'Escola (licença)', 'COMPRA' => 'Compra', 'BOLSA' => 'Bolsa', 'MANUAL' => 'Matrícula manual'];
$serMat = [];
foreach ($origens as $cod => $nome) $serMat[] = ['nome' => $nome, 'valores' => array_column(serie_tempo(array_column(array_filter($linhas, fn($l) => $l['origem'] === $cod), 'inicio'), $f)['pontos'], 'valor')];
$serMat = array_values(array_filter($serMat, fn($s) => array_sum($s['valores']) > 0));
$sPart = serie_tempo(array_column($partFeitas, 'chegada'), $f);

// funil e tabelas
$funil = [
    ['rotulo' => 'Matriculados', 'valor' => count($linhas)],
    ['rotulo' => 'Começaram', 'valor' => count(array_filter($linhas, fn($l) => $l['aulas_feitas'] > 0 || $l['entregues'] > 0))],
    ['rotulo' => 'Passaram da metade', 'valor' => count(array_filter($linhas, fn($l) => $l['pct'] >= 50))],
    ['rotulo' => 'Concluíram as aulas', 'valor' => count(array_filter($linhas, fn($l) => $l['pct'] >= 100))],
    ['rotulo' => 'Com certificado', 'valor' => count(array_filter($linhas, fn($l) => $l['certificado']))],
];
$base = max(1, $funil[0]['valor']);
foreach ($funil as &$fu) $fu['texto'] = numero_br($fu['valor']) . ' (' . round($fu['valor'] / $base * 100) . '%)';
unset($fu);
$porCurso = [];
foreach ($linhas as $l) {
    $c = &$porCurso[$l['curso_id']];
    $c['curso'] = $l['curso']; $c['alunos'] = ($c['alunos'] ?? 0) + 1; $c['pct'][] = $l['pct'];
    $c['ativos'] = ($c['ativos'] ?? 0) + ($l['ativo_no_periodo'] ? 1 : 0); $c['aulas'] = ($c['aulas'] ?? 0) + $l['aulas_no_periodo'];
    $c['aprovadas'] = ($c['aprovadas'] ?? 0) + $l['aprovadas']; $c['aguardando'] = ($c['aguardando'] ?? 0) + $l['aguardando'];
    if ($l['nota'] !== null) $c['notas'][] = $l['nota'];
    $c['certs'] = ($c['certs'] ?? 0) + ($l['certificado'] ? 1 : 0); $c['parados'] = ($c['parados'] ?? 0) + (in_array($l['situacao'], ['Parado', 'Não começou'], true) ? 1 : 0);
    unset($c);
}
$receitaCurso = [];
foreach ($vendas as $v) $receitaCurso[$v['curso_id']] = ($receitaCurso[$v['curso_id']] ?? 0) + $v['valor_centavos'];
$porEscola = [];
foreach ($linhas as $l) {
    $k = $l['org_id'] ?? ($l['particular'] ? '_part' : '_direta');
    $e = &$porEscola[$k];
    $e['nome'] = $l['escola'] ?? ($l['particular'] ? 'Alunos particulares' : 'Venda direta (sem escola)');
    $e['alunos'][$l['usuario_id']] = true; if ($l['ativo_no_periodo']) $e['ativos'][$l['usuario_id']] = true;
    $e['pct'][] = $l['pct']; $e['aulas'] = ($e['aulas'] ?? 0) + $l['aulas_no_periodo']; $e['certs'] = ($e['certs'] ?? 0) + ($l['certificado'] ? 1 : 0);
    if ($l['nota'] !== null) $e['notas'][] = $l['nota'];
    $e['org_id'] = $l['org_id'];
    unset($e);
}
$finEscola = array_column(todos('SELECT org_id, fin_situacao, fin_valor_centavos FROM dados_escola'), null, 'org_id');
$porProf = [];
foreach ($part as $p) {
    $q = &$porProf[$p['professor_id']];
    $q['nome'] = $p['professor']; $q['aulas'] = ($q['aulas'] ?? 0) + 1; $q['min'] = ($q['min'] ?? 0) + (int) ($p['minutos'] ?? 0);
    $q['alunos'][$p['aluno_id']] = true; $q[$p['status']] = ($q[$p['status']] ?? 0) + 1;
    if (!$p['horario_valido']) $q['sem_horario'] = ($q['sem_horario'] ?? 0) + 1;
    unset($q);
}
$media = fn(array $a) => $a ? array_sum($a) / count($a) : null;
uasort($porEscola, fn($a, $c) => count($c['alunos']) <=> count($a['alunos']));
usort($atencao, fn($a, $c) => strcmp((string) $a['ultima'], (string) $c['ultima']));

cabecalho('Painel de dados');
$periodos = ['30' => 'Últimos 30 dias', '90' => 'Últimos 90 dias', '365' => 'Últimos 12 meses', 'tudo' => 'Desde o início', 'outro' => 'Escolher datas'];
?>
<p class="pequeno nao-imprimir"><a href="<?= e(url('admin')) ?>">← Administração</a></p>
<div class="linha">
  <h1>Painel de dados</h1>
  <span class="acoes nao-imprimir"><button type="button" class="btn sec mini" data-imprimir>Imprimir ou salvar PDF</button></span>
</div>
<p class="suave">De <?= e(date('d/m/Y', strtotime($f['de']))) ?> a <?= e(date('d/m/Y', strtotime($f['ate']))) ?>
  · <?= $f['curso'] ? e($cursoDe($f['curso'])) : 'todos os cursos' ?>
  · <?= $f['seg'] === '' ? 'todos os alunos' : ($f['seg'] === 'direta' ? 'venda direta' : ($f['seg'] === 'particular' ? 'alunos particulares' : e((array_column($escolas, 'nome', 'id'))[substr($f['seg'], 4)] ?? ''))) ?></p>

<form method="get" action="index.php" class="cartao campos filtros-dados nao-imprimir">
  <input type="hidden" name="r" value="dados">
  <label>Período<select name="periodo" data-periodo><?php foreach ($periodos as $k => $v): ?><option value="<?= $k ?>" <?= $f['periodo'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach ?></select></label>
  <label data-datas <?= $f['periodo'] === 'outro' ? '' : 'hidden' ?>>De<input type="date" name="de" value="<?= e($f['de']) ?>"></label>
  <label data-datas <?= $f['periodo'] === 'outro' ? '' : 'hidden' ?>>Até<input type="date" name="ate" value="<?= e($f['ate']) ?>"></label>
  <label>Curso<select name="curso"><option value="">Todos os cursos</option><?php foreach ($nomeCurso as $id => $t): ?><option value="<?= e($id) ?>" <?= $f['curso'] === $id ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select></label>
  <label>Alunos<select name="seg"><option value="">Todos</option><option value="direta" <?= $f['seg'] === 'direta' ? 'selected' : '' ?>>Venda direta (sem escola)</option><option value="particular" <?= $f['seg'] === 'particular' ? 'selected' : '' ?>>Alunos particulares</option>
    <?php foreach ($escolas as $o): ?><option value="org:<?= e($o['id']) ?>" <?= $f['seg'] === 'org:' . $o['id'] ? 'selected' : '' ?>><?= e($o['nome']) ?></option><?php endforeach ?></select></label>
  <div><button class="btn">Atualizar</button></div>
</form>

<div class="numeros-relatorio">
  <div class="cartao"><strong><?= numero_br($alunosUnicos) ?></strong><span>alunos matriculados</span></div>
  <div class="cartao"><strong><?= numero_br($ativos) ?></strong><span>alunos ativos no período</span></div>
  <div class="cartao"><strong><?= numero_br($novas) ?></strong><span>novas matrículas</span></div>
  <div class="cartao"><strong><?= numero_br($conta('aula_concluida')) ?></strong><span>aulas concluídas</span></div>
  <div class="cartao"><strong><?= numero_br($conta('entrega_enviada')) ?></strong><span>projetos enviados (<?= numero_br($conta('entrega_aprovada')) ?> aprovados)</span></div>
  <div class="cartao"><strong><?= $notasPer ? numero_br($media($notasPer), 1) : '—' ?></strong><span>nota média nos projetos (0 a 10)</span></div>
  <div class="cartao"><strong><?= numero_br($conta('certificado')) ?></strong><span>certificados emitidos</span></div>
  <div class="cartao <?= $atencao ? 'atencao' : '' ?>"><strong><?= numero_br(count($atencao)) ?></strong><span>matrículas paradas ou sem começar</span></div>
  <div class="cartao"><strong><?= e(reais($receita)) ?></strong><span>vendas pagas no período</span></div>
  <div class="cartao"><strong><?= numero_br(count($partFeitas)) ?></strong><span>aulas particulares (<?= numero_br($horas, 1) ?> h)</span></div>
  <div class="cartao"><strong><?= $respondidas ? round($confirmadas / $respondidas * 100) . '%' : '—' ?></strong><span>aulas particulares confirmadas pelo responsável</span></div>
</div>

<section class="cartao bloco-grafico">
  <h2>Aulas concluídas por <?= $sAulas['por_mes'] ? 'mês' : 'semana' ?></h2>
  <?= grafico_barras('Aulas concluídas', $sAulas['pontos'], [['nome' => 'Aulas concluídas', 'valores' => array_column($sAulas['pontos'], 'valor')]], 'aulas') ?>
  <?= tabela_do_grafico($sAulas['pontos'], [['nome' => 'Aulas concluídas', 'valores' => array_column($sAulas['pontos'], 'valor')]]) ?>
</section>

<div class="grade-graficos">
  <section class="cartao bloco-grafico">
    <h2>Projetos enviados por <?= $sEntregas['por_mes'] ? 'mês' : 'semana' ?></h2>
    <?= grafico_barras('Projetos enviados', $sEntregas['pontos'], [['nome' => 'Projetos enviados', 'valores' => array_column($sEntregas['pontos'], 'valor')]], 'projetos', 230, 460) ?>
    <?= tabela_do_grafico($sEntregas['pontos'], [['nome' => 'Projetos enviados', 'valores' => array_column($sEntregas['pontos'], 'valor')]]) ?>
  </section>
  <section class="cartao bloco-grafico">
    <h2>Novas matrículas por origem</h2>
    <?php if ($serMat): ?>
      <?= count($serMat) > 1 ? legenda(array_column($serMat, 'nome')) : '' ?>
      <?= grafico_barras('Novas matrículas por origem', $sAulas['pontos'], $serMat, 'matrículas', 230, 460) ?>
      <?= tabela_do_grafico($sAulas['pontos'], $serMat) ?>
    <?php else: ?><p class="suave">Nenhuma matrícula nova no período.</p><?php endif ?>
  </section>
</div>

<section class="cartao bloco-grafico">
  <h2>Funil dos alunos<?= $f['curso'] ? '' : ' (todos os cursos)' ?></h2>
  <p class="pequeno suave">Cada aluno conta uma vez por curso. Percentuais em relação aos matriculados.</p>
  <?= grafico_horizontal('Funil dos alunos', $funil) ?>
</section>

<h2>Por curso</h2>
<?php if (!$porCurso): ?><p class="suave">Nenhum aluno com esses filtros.</p><?php else: ?>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Curso</th><th>Alunos</th><th>Ativos no período</th><th>Progresso médio</th><th>Aulas concluídas no período</th><th>Projetos aprovados</th><th>Aguardando correção</th><th>Nota média</th><th>Certificados</th><th>Parados ou sem começar</th><th>Vendas no período</th></tr></thead>
  <tbody><?php foreach ($porCurso as $cid => $c): ?>
    <tr><td><?= e($c['curso']) ?></td><td><?= $c['alunos'] ?></td><td><?= $c['ativos'] ?></td><td><?= round($media($c['pct'])) ?>%</td><td><?= $c['aulas'] ?></td>
      <td><?= $c['aprovadas'] ?></td><td><?= $c['aguardando'] ?></td><td><?= isset($c['notas']) ? numero_br($media($c['notas']), 1) : '—' ?></td><td><?= $c['certs'] ?></td><td><?= $c['parados'] ?></td><td><?= e(reais($receitaCurso[$cid] ?? 0)) ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>

<h2>Por escola e tipo de aluno</h2>
<?php if (!$porEscola): ?><p class="suave">Nenhum aluno com esses filtros.</p><?php else: ?>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Escola ou grupo</th><th>Alunos</th><th>Ativos no período</th><th>Progresso médio</th><th>Aulas concluídas no período</th><th>Nota média</th><th>Certificados</th><th>Mensalidade</th><th>Situação financeira</th><th></th></tr></thead>
  <tbody><?php foreach ($porEscola as $k => $e): $fin = $e['org_id'] ? ($finEscola[$e['org_id']] ?? null) : null; ?>
    <tr><td><?= e($e['nome']) ?></td><td><?= count($e['alunos']) ?></td><td><?= count($e['ativos'] ?? []) ?></td><td><?= round($media($e['pct'])) ?>%</td><td><?= $e['aulas'] ?></td>
      <td><?= isset($e['notas']) ? numero_br($media($e['notas']), 1) : '—' ?></td><td><?= $e['certs'] ?></td>
      <td><?= $fin && $fin['fin_valor_centavos'] !== null ? e(reais((int) $fin['fin_valor_centavos'])) : '—' ?></td><td><?= $fin ? etiqueta_situacao($fin['fin_situacao']) : '—' ?></td>
      <td><?php if ($e['org_id']): ?><a href="<?= e(url('relatorio', ['org' => $e['org_id']])) ?>">Relatório</a><?php endif ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>

<h2>Aulas particulares</h2>
<?php if (str_starts_with($f['seg'], 'org:') || $f['seg'] === 'direta' || $f['curso']): ?>
  <p class="suave">As aulas particulares não são ligadas a escola nem a curso. Escolha "Todos" ou "Alunos particulares" e "Todos os cursos" para vê-las.</p>
<?php elseif (!$part): ?>
  <p class="suave">Nenhuma aula particular no período.</p>
<?php else: ?>
  <div class="grade-graficos">
    <section class="cartao bloco-grafico">
      <h2>Aulas particulares por <?= $sPart['por_mes'] ? 'mês' : 'semana' ?></h2>
      <?= grafico_barras('Aulas particulares', $sPart['pontos'], [['nome' => 'Aulas particulares', 'valores' => array_column($sPart['pontos'], 'valor')]], 'aulas', 230, 460) ?>
      <?= tabela_do_grafico($sPart['pontos'], [['nome' => 'Aulas particulares', 'valores' => array_column($sPart['pontos'], 'valor')]]) ?>
    </section>
    <section class="cartao bloco-grafico">
      <h2>Horas de aula por professor</h2>
      <?= grafico_horizontal('Horas de aula particular por professor', array_values(array_map(fn($q) => ['rotulo' => $q['nome'], 'valor' => $q['min'] / 60, 'texto' => numero_br($q['min'] / 60, 1) . ' h', 'dica' => $q['aulas'] . ' aulas, ' . numero_br($q['min'] / 60, 1) . ' h'], $porProf)), 0, 460) ?>
    </section>
  </div>
  <div class="cartao tabela-rolagem"><table>
    <thead><tr><th>Professor</th><th>Aulas</th><th>Horas</th><th>Alunos</th><th>Confirmadas</th><th>Aguardando responsável</th><th>Contestadas</th><th>Sem horário de saída válido</th></tr></thead>
    <tbody><?php foreach ($porProf as $q): ?>
      <tr><td><?= e($q['nome']) ?></td><td><?= $q['aulas'] ?></td><td><?= numero_br($q['min'] / 60, 1) ?></td><td><?= count($q['alunos']) ?></td>
        <td><?= $q['CONFIRMADA'] ?? 0 ?></td><td><?= $q['AGUARDANDO'] ?? 0 ?></td><td><?= ($q['CONTESTADA'] ?? 0) ? '<span class="etiqueta erro">' . $q['CONTESTADA'] . '</span>' : 0 ?></td>
        <td><?= ($q['sem_horario'] ?? 0) ? '<span class="etiqueta alerta">' . $q['sem_horario'] . '</span>' : 0 ?></td></tr>
    <?php endforeach ?></tbody>
  </table></div>
  <p class="pequeno suave">Horas contam só aulas com chegada e saída registradas e duração de até 8 horas; as outras aparecem em "Sem horário de saída válido".</p>
<?php endif ?>

<h2>Precisam de atenção</h2>
<p class="pequeno suave">Matrículas sem nenhuma atividade ou paradas há <?= DADOS_PARADO_DIAS ?> dias ou mais (sem certificado). Os 30 mais antigos.</p>
<?php if (!$atencao): ?><p class="suave">Ninguém parado. 🎉</p><?php else: ?>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Aluno</th><th>Curso</th><th>Escola</th><th>Progresso</th><th>Última atividade</th><th>Situação</th></tr></thead>
  <tbody><?php foreach (array_slice($atencao, 0, 30) as $l): ?>
    <tr><td><a href="<?= e(url('aluno', ['id' => $l['usuario_id']])) ?>"><?= e($l['nome']) ?></a></td><td><?= e($l['curso']) ?></td><td><?= e($l['escola'] ?? ($l['particular'] ? 'Particular' : 'Venda direta')) ?></td>
      <td><?= $l['pct'] ?>%</td><td><?= $l['ultima'] ? e(data_br($l['ultima'])) : '—' ?></td><td><span class="etiqueta <?= $l['situacao'] === 'Parado' ? 'erro' : 'alerta' ?>"><?= e($l['situacao']) ?></span></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>

<h2>Dados para análise (planilhas)</h2>
<div class="cartao nao-imprimir">
  <p class="pequeno suave" style="margin-top:0">Com os mesmos filtros acima. Abrem no Excel e no Google Planilhas (separador ponto e vírgula).</p>
  <ul class="lista-planilhas">
    <li><a class="btn sec mini" href="<?= e(url('dados', $params + ['csv' => 'alunos'])) ?>">Alunos × cursos</a> uma linha por aluno em cada curso: escola, turma, progresso, projetos, notas, última atividade, situação e certificado.</li>
    <li><a class="btn sec mini" href="<?= e(url('dados', $params + ['csv' => 'atividades'])) ?>">Atividades</a> cada aula concluída, projeto enviado e corrigido, certificado e aula particular, com data e hora.</li>
    <li><a class="btn sec mini" href="<?= e(url('dados', $params + ['csv' => 'particulares'])) ?>">Aulas particulares</a> chegada, saída, duração, professor, aluno, conteúdo e resposta do responsável.</li>
    <li><a class="btn sec mini" href="<?= e(url('dados', $params + ['csv' => 'vendas'])) ?>">Vendas</a> pedidos pagos, com curso e valor.</li>
  </ul>
</div>
<?php rodape();
