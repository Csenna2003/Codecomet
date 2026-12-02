<?php
$u = exigir_usuario();
$lista = conversas_do_usuario($u);
if (!$lista && !eh_admin($u)) ir('painel');
cabecalho('Mensagens');
?>
<h1>Mensagens</h1>
<p class="suave">Conversas das aulas particulares: professor, aluno e responsável juntos<?= eh_admin($u) ? '. Você vê todas.' : ', acompanhadas pela administração.' ?></p>
<?php if (!$lista): ?><p class="suave">Nenhum aluno particular ainda.</p><?php endif ?>
<div class="lista-conversas">
<?php foreach ($lista as $c): ?>
  <a class="cartao conversa-item" href="<?= e(url('conversa', ['id' => $c['id']])) ?>">
    <span><strong><?= e($c['aluno_nome']) ?></strong> <span class="suave">com <?= e($c['professor_nome']) ?> · responsável: <?= e($c['responsavel_nome']) ?></span>
      <?= $c['ativo'] ? '' : ' <span class="etiqueta">Encerrada</span>' ?><?= eh_admin($u) && $c['denuncias'] ? ' <span class="etiqueta erro">⚑ ' . (int) $c['denuncias'] . ' denúncia(s)</span>' : '' ?></span>
    <span class="pequeno suave"><?= $c['ultima'] ? e(date('d/m H:i', strtotime($c['ultima']))) : 'sem mensagens' ?>
      <?= (int) $c['nao_lidas'] && !eh_admin($u) ? ' <span class="badge">' . (int) $c['nao_lidas'] . '</span>' : '' ?></span>
  </a>
<?php endforeach ?>
</div>
<?php rodape();
