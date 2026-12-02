<?php
// Uma conversa: por login (professor, aluno, administração) ou pelo link do responsável (?t=...).
$t = get('t');
$u = usuario_atual();
if ($t !== '') {
    $v = vinculo_por_token($t);
    $papel = $v ? 'RESPONSAVEL' : null;
    $eu = ['RESPONSAVEL', null]; $leitor = 'resp'; $sufixo = '&t=' . $t; $campos = ['t' => $t];
} else {
    $u = exigir_usuario();
    $v = vinculo_conversa(get('id'));
    $papel = $v ? papel_conversa($u, $v) : null;
    $eu = [$papel, $u['id']]; $leitor = 'u:' . $u['id']; $sufixo = ''; $campos = ['particular_id' => $v['id'] ?? ''];
}
if (!$v || !$papel) {
    if ($t !== '') { cabecalho('Conversa', true); echo '<p class="aviso erro">Este link de conversa não vale mais. Peça ao professor que envie um link novo.</p>'; rodape(); return; }
    nao_encontrado();
}
$depois = max(0, (int) get('depois'));
$msgs = array_reverse(mensagens_da_conversa($v['id'], $depois));
marcar_lida($v['id'], $leitor);
$podeDenunciar = $papel !== 'ADMIN';
if (get('parcial') === '1') {
    // atualização automática: só as mensagens novas
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/html; charset=utf-8');
    foreach ($msgs as $m) echo html_mensagem($m, $eu, $sufixo, $podeDenunciar);
    exit;
}
$aberta = $v['ativo'] || $papel === 'ADMIN';
cabecalho('Conversa: ' . $v['aluno_nome'], $papel === 'RESPONSAVEL');
?>
<?php if ($papel !== 'RESPONSAVEL'): ?><p class="pequeno"><a href="<?= e(url('conversas')) ?>">← Mensagens</a></p><?php endif ?>
<h1>Conversa: <?= e($v['aluno_nome']) ?></h1>
<p class="suave pequeno">Professor(a) <?= e($v['professor_nome']) ?> · aluno(a) <?= e($v['aluno_nome']) ?> · responsável <?= e($v['responsavel_nome']) ?>.
  Esta conversa é acompanhada pela administração da <?= e(nome_site()) ?>. Não compartilhe senhas nem dados de pagamento por aqui.</p>
<?php if ($papel === 'ADMIN' && valor('SELECT 1 FROM mensagens WHERE particular_id = ? AND denunciada_em IS NOT NULL AND denuncia_vista = 0', [$v['id']])): ?>
  <div class="aviso erro linha"><span>Há mensagens denunciadas nesta conversa (marcadas com ⚑).</span><?= botao_acao('marcar_denuncias_vistas', 'Marcar como vistas', ['particular_id' => $v['id']], 'btn mini sec') ?></div>
<?php endif ?>
<?php if (in_array($papel, ['PROFESSOR', 'ADMIN'], true) && $v['ativo']):
    $link = link_conversa_responsavel($v['id']);
    $wa = 'https://wa.me/' . telefone_whatsapp($v['responsavel_telefone']) . '?text=' . rawurlencode("Olá, {$v['responsavel_nome']}! Este é o link da conversa das aulas particulares de {$v['aluno_nome']} com {$v['professor_nome']} (não precisa de senha): $link"); ?>
  <details class="cartao pequeno"><summary>Enviar o link da conversa ao responsável</summary>
    <p>O responsável entra por este link, sem senha: <code><?= e($link) ?></code></p>
    <p class="acoes"><a class="btn mini" href="<?= e($wa) ?>" target="_blank" rel="noopener">Enviar pelo WhatsApp</a>
      <?= botao_acao('novo_link_conversa', 'Trocar o link (o antigo para de funcionar)', ['particular_id' => $v['id']], 'btn mini sec', 'Criar um link novo? O link que o responsável tem hoje deixa de funcionar.') ?></p>
  </details>
<?php endif ?>

<div class="cartao conversa" data-conversa="<?= e('index.php?r=conversa&parcial=1' . ($t !== '' ? '&t=' . $t : '&id=' . $v['id'])) ?>">
  <ol class="mensagens" id="mensagens" aria-live="polite">
    <?php if (!$msgs): ?><li class="suave pequeno vazio">Nenhuma mensagem ainda. Escreva a primeira!</li><?php endif ?>
    <?php foreach ($msgs as $m) echo html_mensagem($m, $eu, $sufixo, $podeDenunciar); ?>
  </ol>
</div>
<?php if ($aberta): ?>
  <?= abrir_form('enviar_mensagem', 'cartao pilha form-mensagem', $campos, true) ?>
    <label class="sr">Mensagem<textarea name="texto" rows="3" maxlength="<?= MSG_MAX ?>" placeholder="Escreva sua mensagem…"></textarea></label>
    <div class="linha"><label class="pequeno">📷 Foto (opcional)<input type="file" name="foto" accept="image/*" data-reduzir-fotos data-max="1" data-limite="<?= limite_arquivo() ?>"><span class="pequeno" data-fotos-status></span></label>
      <button class="btn">Enviar</button></div>
  </form>
<?php else: ?>
  <p class="aviso alerta">Esta conversa foi encerrada porque as aulas particulares terminaram.</p>
<?php endif ?>
<?php if ($podeDenunciar): ?>
  <?= abrir_form('denunciar_mensagem', '', $campos + ['mensagem_id' => '', 'motivo' => '']) ?></form>
<?php endif ?>
<?php rodape();
