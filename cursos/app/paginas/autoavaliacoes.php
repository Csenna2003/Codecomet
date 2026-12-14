<?php
exigir_admin();
$anoAtual = ano_autoavaliacao();
$ano = (int) get('ano') ?: $anoAtual;
$profs = professores_para_avaliar();
$avs = [];
foreach (todos('SELECT * FROM autoavaliacoes WHERE ano = ?', [$ano]) as $a) {
    $a['respostas'] = json_decode((string) $a['respostas'], true) ?: [];
    $a['textos'] = json_decode((string) $a['textos'], true) ?: [];
    $a['medias'] = medias_autoavaliacao($a['respostas']);
    $avs[$a['usuario_id']] = $a;
}
// Quem tem autoavaliação mas deixou de ser professor continua aparecendo.
$ids = array_column($profs, 'id');
foreach (array_diff(array_keys($avs), $ids) as $sobra) $profs[] = um('SELECT id, nome, email FROM usuarios WHERE id = ?', [$sobra]);

$situacao = function (?array $a): string {
    if (!$a) return 'Não começou';
    if ($a['status'] === 'RASCUNHO') return 'Rascunho';
    return $a['devolutiva_em'] ? 'Com devolutiva' : 'Enviada';
};

if (get('csv') === '1') {
    $cab = ['Professor', 'E-mail', 'Situação', 'Enviada em'];
    foreach (AUTOAVALIACAO as [$titulo]) $cab[] = $titulo;
    $cab = array_merge($cab, ['Média geral dos itens', 'Avaliação geral (professor)', 'Avaliação da gestão'], array_values(TEXTOS_AUTO), ['Devolutiva']);
    $linhas = [];
    foreach ($profs as $p) {
        $a = $avs[$p['id']] ?? null;
        $l = [$p['nome'], $p['email'], $situacao($a), $a ? data_hora_br($a['enviada_em']) : ''];
        foreach (AUTOAVALIACAO as $bloco => $_) $l[] = $a && $a['medias'][$bloco] !== null ? media_br($a['medias'][$bloco]) : '';
        $l[] = $a ? ($a['medias']['_geral'] === null ? '' : media_br($a['medias']['_geral'])) : '';
        $l[] = $a ? (ESCALA_GERAL[(int) $a['nota_geral']] ?? '') : '';
        $l[] = $a ? (ESCALA_GERAL[(int) $a['nota_gestao']] ?? '') : '';
        foreach (TEXTOS_AUTO as $k => $_) $l[] = $a['textos'][$k] ?? '';
        $l[] = $a['devolutiva'] ?? '';
        $linhas[] = $l;
    }
    enviar_csv("autoavaliacoes-$ano.csv", $cab, $linhas);
}

$enviadas = array_filter($avs, fn($a) => $a['status'] === 'ENVIADA');
$mediaEquipe = [];
foreach (array_merge(array_keys(AUTOAVALIACAO), ['_geral']) as $b) {
    $vals = array_filter(array_map(fn($a) => $a['medias'][$b], $enviadas), fn($v) => $v !== null);
    $mediaEquipe[$b] = $vals ? array_sum($vals) / count($vals) : null;
}
$anos = array_unique(array_merge([$anoAtual], array_map('intval', array_column(todos('SELECT DISTINCT ano FROM autoavaliacoes ORDER BY ano DESC'), 'ano'))));
rsort($anos);
cabecalho('Autoavaliações ' . $ano);
?>
<p class="pequeno"><a href="<?= e(url('admin')) ?>">← Administração</a></p>
<div class="linha">
  <h1>Autoavaliações dos professores · <?= $ano ?></h1>
  <span class="acoes">
    <?php foreach ($anos as $an): ?><a class="btn mini <?= $an === $ano ? '' : 'sec' ?>" href="<?= e(url('autoavaliacoes', ['ano' => $an])) ?>"><?= $an ?></a><?php endforeach ?>
    <a class="btn mini sec" href="<?= e(url('autoavaliacoes', ['ano' => $ano, 'csv' => 1])) ?>">Baixar planilha</a>
  </span>
</div>
<p class="suave">Cada professor responde no próprio painel (botão <strong>Minha autoavaliação</strong>). Abra uma autoavaliação enviada para ler as respostas, ver os números da plataforma e escrever a devolutiva.</p>

<div class="grade">
  <div class="cartao"><h3><?= count($enviadas) ?> de <?= count($profs) ?></h3><span class="suave">enviadas</span></div>
  <div class="cartao"><h3><?= count(array_filter($enviadas, fn($a) => $a['devolutiva_em'])) ?></h3><span class="suave">com devolutiva</span></div>
  <div class="cartao"><h3><?= media_br($mediaEquipe['_geral']) ?></h3><span class="suave">média da equipe (1 a 5)</span></div>
</div>

<?php if ($enviadas): ?>
<h2>Média da equipe por área</h2>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Área</th><th>Média</th><th></th></tr></thead>
  <tbody><?php foreach (AUTOAVALIACAO as $bloco => [$titulo]): $m = $mediaEquipe[$bloco]; ?>
    <tr><td><?= e($titulo) ?></td><td><strong><?= media_br($m) ?></strong></td><td style="min-width:140px"><?= $m === null ? '' : barra((int) round(($m - 1) * 25)) ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<p class="pequeno suave">As médias usam só as autoavaliações enviadas e não contam as respostas "Não se aplica". A área com a menor média é um bom tema para a próxima formação da equipe.</p>
<?php endif ?>

<h2>Professores</h2>
<?php if (!$profs): ?><p class="suave">Nenhum professor cadastrado. Cadastre em <a href="<?= e(url('professores')) ?>">Professores</a>.</p><?php else: ?>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Professor</th><th>Situação</th><th>Média dos itens</th><th>Geral (professor)</th><th>Geral (gestão)</th><th></th></tr></thead>
  <tbody><?php foreach ($profs as $p): $a = $avs[$p['id']] ?? null; $s = $situacao($a); ?>
    <tr>
      <td><?= e($p['nome']) ?><br><span class="pequeno suave"><?= e($p['email']) ?></span></td>
      <td><span class="etiqueta <?= ['Não começou' => '', 'Rascunho' => 'alerta', 'Enviada' => 'alerta', 'Com devolutiva' => 'ok'][$s] ?>"><?= e($s === 'Enviada' ? 'Enviada · falta devolutiva' : $s) ?></span></td>
      <td><?= $a && $a['status'] === 'ENVIADA' ? media_br($a['medias']['_geral']) : '—' ?></td>
      <td><?= $a && $a['status'] === 'ENVIADA' ? e(ESCALA_GERAL[(int) $a['nota_geral']] ?? '—') : '—' ?></td>
      <td><?= e(ESCALA_GERAL[(int) ($a['nota_gestao'] ?? 0)] ?? '—') ?></td>
      <td><a class="btn mini <?= $s === 'Enviada' ? '' : 'sec' ?>" href="<?= e(url('autoavaliacao', ['id' => $p['id'], 'ano' => $ano])) ?>"><?= $s === 'Enviada' ? 'Ler e dar devolutiva' : 'Abrir' ?></a></td>
    </tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
<?php rodape();
