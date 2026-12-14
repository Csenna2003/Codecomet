<?php
$u = exigir_usuario();
$admin = eh_admin($u);
$id = get('id') ?: $u['id'];
$proprio = $id === $u['id'];
if (!$proprio && !$admin) nao_encontrado();
if ($proprio && !eh_professor($u)) ir('painel');
$prof = um('SELECT id, nome, email FROM usuarios WHERE id = ?', [$id]);
if (!$prof) nao_encontrado();

$anoAtual = ano_autoavaliacao();
$ano = (int) get('ano') ?: $anoAtual;
$a = autoavaliacao($id, $ano);
$editavel = $proprio && $ano === $anoAtual && (!$a || $a['status'] === 'RASCUNHO');
$resp = $a['respostas'] ?? [];
$textos = $a['textos'] ?? [];
$medias = medias_autoavaliacao($resp);
$num = numeros_do_professor($id, $ano);
$anos = array_unique(array_merge([$anoAtual], array_map('intval', array_column(todos('SELECT ano FROM autoavaliacoes WHERE usuario_id = ? ORDER BY ano DESC', [$id]), 'ano'))));
rsort($anos);

cabecalho('Autoavaliação ' . $ano);
?>
<p class="pequeno"><a href="<?= e(url($admin && !$proprio ? 'autoavaliacoes' : 'painel', $admin && !$proprio ? ['ano' => $ano] : [])) ?>">← Voltar</a></p>
<div class="linha">
  <h1><?= $proprio ? 'Minha autoavaliação' : 'Autoavaliação: ' . e($prof['nome']) ?> · <?= $ano ?></h1>
  <?php if (count($anos) > 1): ?><span class="acoes"><?php foreach ($anos as $an): ?><a class="btn mini <?= $an === $ano ? '' : 'sec' ?>" href="<?= e(url('autoavaliacao', ($proprio ? [] : ['id' => $id]) + ['ano' => $an])) ?>"><?= $an ?></a><?php endforeach ?></span><?php endif ?>
</div>

<?php if (!$a): ?>
  <p class="etiqueta">Não começou</p>
<?php elseif ($a['status'] === 'RASCUNHO'): ?>
  <p class="etiqueta alerta">Rascunho · salvo em <?= e(data_hora_br($a['atualizado_em'])) ?></p>
<?php else: ?>
  <p class="etiqueta ok">Enviada em <?= e(data_hora_br($a['enviada_em'])) ?><?= $a['devolutiva_em'] ? ' · com devolutiva da gestão' : '' ?></p>
<?php endif ?>

<?php if ($editavel): ?>
<div class="cartao">
  <p>Este é um momento para olhar para o seu ano com sinceridade: não é uma prova. Para cada frase, marque com que frequência ela acontece no seu dia a dia.
  Use <strong>Não se aplica</strong> quando a situação não faz parte do seu trabalho (por exemplo, quem não tem alunos particulares).</p>
  <p class="pequeno suave" style="margin:0">Você pode salvar o rascunho e continuar depois. Depois de enviar, a gestão lê, compara com os números abaixo e escreve uma devolutiva para você.</p>
</div>
<?php endif ?>

<h2>Seus números na plataforma em <?= $ano ?></h2>
<div class="cartao">
  <ul class="numeros-auto">
    <li><strong><?= $num['aulas'] ?></strong> aulas particulares registradas<?= $num['alunos'] ? ' (' . $num['alunos'] . ' aluno' . ($num['alunos'] > 1 ? 's' : '') . ')' : '' ?></li>
    <li><strong><?= e(number_format($num['horas'], 1, ',', '')) ?> h</strong> de aula com chegada e saída registradas</li>
    <li><strong><?= $num['confirmadas_pct'] === null ? '—' : $num['confirmadas_pct'] . '%' ?></strong> das aulas confirmadas pelo responsável<?= $num['contestadas'] ? ' · <span class="etiqueta alerta">' . $num['contestadas'] . ' contestada(s)</span>' : '' ?></li>
    <li><strong><?= $num['sem_saida'] ?></strong> aula(s) sem horário de saída válido · <strong><?= $num['chegada_manual'] ?></strong> com chegada digitada depois</li>
    <li><strong><?= $num['correcoes'] ?></strong> projetos corrigidos<?= $num['dias_correcao'] !== null ? ' · os alunos esperaram em média <strong>' . e(number_format($num['dias_correcao'], 1, ',', '')) . ' dia(s)</strong> pela correção' : '' ?></li>
    <li><strong><?= $num['mensagens'] ?></strong> mensagens enviadas para alunos e responsáveis</li>
  </ul>
  <p class="pequeno suave" style="margin:0">A plataforma só conhece o que passa por ela: aulas nas escolas, reuniões e o dia a dia com a coordenação não aparecem aqui.</p>
</div>

<?php if ($editavel): ?>
<?= abrir_form('salvar_autoavaliacao', 'pilha') ?>
  <?php foreach (AUTOAVALIACAO as $bloco => [$titulo, $itens]): ?>
  <fieldset class="cartao bloco-auto">
    <legend><h3><?= e($titulo) ?></h3></legend>
    <?php foreach ($itens as $cod => $frase): $v = $resp[$cod] ?? null; ?>
    <div class="item-auto" role="radiogroup" aria-label="<?= e($frase) ?>">
      <p><?= e($frase) ?></p>
      <div class="escala">
        <?php foreach (ESCALA_AUTO as $n => $rot): ?><label><input type="radio" name="r_<?= e($cod) ?>" value="<?= $n ?>" <?= $v === $n ? 'checked' : '' ?>><span><?= e($rot) ?></span></label><?php endforeach ?>
        <label class="na"><input type="radio" name="r_<?= e($cod) ?>" value="na" <?= $v === 0 ? 'checked' : '' ?>><span>Não se aplica</span></label>
      </div>
    </div>
    <?php endforeach ?>
  </fieldset>
  <?php endforeach ?>

  <fieldset class="cartao bloco-auto">
    <legend><h3>Avaliação geral do meu ano</h3></legend>
    <div class="item-auto" role="radiogroup" aria-label="Avaliação geral">
      <p>No geral, como foi o meu desempenho este ano?</p>
      <div class="escala"><?php foreach (ESCALA_GERAL as $n => $rot): ?><label><input type="radio" name="nota_geral" value="<?= $n ?>" <?= (int) ($a['nota_geral'] ?? 0) === $n ? 'checked' : '' ?>><span><?= e($rot) ?></span></label><?php endforeach ?></div>
    </div>
    <?php foreach (TEXTOS_AUTO as $k => $rot): ?>
      <label><?= e($rot) ?><?= in_array($k, ['melhor', 'melhorar'], true) ? '' : ' <span class="suave">(opcional)</span>' ?>
        <textarea name="t_<?= e($k) ?>" rows="3" maxlength="<?= TEXTO_AUTO_MAX ?>"><?= e($textos[$k] ?? '') ?></textarea></label>
    <?php endforeach ?>
  </fieldset>

  <div class="acoes">
    <button class="btn sec" name="enviar" value="0">Salvar rascunho</button>
    <button class="btn" name="enviar" value="1" data-confirmar="Enviar a autoavaliação para a gestão? Depois de enviada, ela não pode mais ser alterada.">Enviar para a gestão</button>
  </div>
</form>

<?php elseif ($a): ?>
  <h2>Resumo</h2>
  <div class="cartao tabela-rolagem"><table>
    <thead><tr><th>Área</th><th>Média (1 a 5)</th><th></th></tr></thead>
    <tbody>
    <?php foreach (AUTOAVALIACAO as $bloco => [$titulo]): $m = $medias[$bloco]; ?>
      <tr><td><?= e($titulo) ?></td><td><strong><?= media_br($m) ?></strong></td><td style="min-width:140px"><?= $m === null ? '<span class="suave pequeno">não se aplica</span>' : barra((int) round(($m - 1) * 25)) ?></td></tr>
    <?php endforeach ?>
    <tr><td><strong>Média de todos os itens</strong></td><td><strong><?= media_br($medias['_geral']) ?></strong></td><td></td></tr>
    <tr><td><strong>Avaliação geral do ano (pelo professor)</strong></td><td colspan="2"><strong><?= e(ESCALA_GERAL[(int) $a['nota_geral']] ?? '—') ?></strong></td></tr>
    </tbody>
  </table></div>

  <?php foreach (TEXTOS_AUTO as $k => $rot): if (($textos[$k] ?? '') === '') continue; ?>
    <div class="cartao"><h3><?= e($rot) ?></h3><p style="white-space:pre-line;margin:0"><?= e($textos[$k]) ?></p></div>
  <?php endforeach ?>

  <h2>Respostas</h2>
  <?php foreach (AUTOAVALIACAO as $bloco => [$titulo, $itens]): ?>
  <div class="cartao tabela-rolagem"><table>
    <thead><tr><th><?= e($titulo) ?></th><th>Resposta</th></tr></thead>
    <tbody><?php foreach ($itens as $cod => $frase): $v = $resp[$cod] ?? null; ?>
      <tr><td><?= e($frase) ?></td><td><?= $v === null ? '<span class="suave">sem resposta</span>' : ($v === 0 ? '<span class="suave">Não se aplica</span>' : e($v . ' · ' . ESCALA_AUTO[$v])) ?></td></tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endforeach ?>
<?php elseif (!$proprio): ?>
  <p class="suave">O professor ainda não começou a autoavaliação de <?= $ano ?>.</p>
<?php endif ?>

<?php if ($a && $a['status'] === 'ENVIADA'): ?>
  <h2>Devolutiva da gestão</h2>
  <?php if ($admin && !$proprio): ?>
    <?= abrir_form('devolutiva_autoavaliacao', 'pilha cartao', ['id' => $a['id']]) ?>
      <label>Como a gestão avalia o ano deste professor
        <select name="nota_gestao"><?= opcoes(ESCALA_GERAL, (string) ($a['nota_gestao'] ?? ''), 'Ainda não avaliado') ?></select></label>
      <label>Devolutiva (o professor lê esta mensagem)
        <textarea name="devolutiva" rows="5" maxlength="<?= TEXTO_AUTO_MAX ?>" placeholder="Pontos fortes que você observou, o que combinaram de melhorar e como a gestão vai apoiar."><?= e($a['devolutiva'] ?? '') ?></textarea></label>
      <?php if (!$a['devolutiva_em']): ?><label class="marcar"><input type="checkbox" name="avisar" value="1" checked> Avisar o professor por e-mail</label><?php endif ?>
      <div class="acoes"><button class="btn">Salvar devolutiva</button></div>
    </form>
    <?php if ($ano === $anoAtual): ?>
      <p class="pequeno"><?= botao_acao('reabrir_autoavaliacao', 'Reabrir para o professor corrigir', ['id' => $a['id']], 'btn mini sec', 'Reabrir? O professor poderá mudar as respostas e precisará enviar de novo.') ?></p>
    <?php endif ?>
  <?php elseif ($a['devolutiva_em'] && trim((string) $a['devolutiva']) !== ''): ?>
    <div class="cartao">
      <?php if ($a['nota_gestao']): ?><p><strong>Avaliação da gestão:</strong> <?= e(ESCALA_GERAL[(int) $a['nota_gestao']]) ?></p><?php endif ?>
      <p style="white-space:pre-line"><?= e($a['devolutiva']) ?></p>
      <p class="pequeno suave" style="margin:0">Escrita em <?= e(data_br($a['devolutiva_em'])) ?></p>
    </div>
  <?php else: ?>
    <p class="suave">A gestão ainda vai ler a sua autoavaliação e escrever uma devolutiva.</p>
  <?php endif ?>
<?php endif ?>
<?php rodape();
