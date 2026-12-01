<?php
exigir_admin();
$al = um('SELECT * FROM usuarios WHERE id = ?', [get('id')]);
if (!$al) nao_encontrado();
$d = um('SELECT * FROM dados_aluno WHERE usuario_id = ?', [$al['id']]) ?? [];
$v = fn($k) => e($d[$k] ?? '');
$matriculas = todos(
    'SELECT a.*, c.titulo, o.nome AS org FROM acessos a JOIN cursos c ON c.id = a.curso_id LEFT JOIN organizacoes o ON o.id = a.org_id
     WHERE a.usuario_id = ? ORDER BY a.status, c.titulo',
    [$al['id']]
);
$cursos = todos("SELECT id, titulo, status FROM cursos WHERE status = 'PUBLICADO' ORDER BY titulo");
$escolasDele = todos(
    "SELECT m.org_id, o.nome, m.papel, (SELECT GROUP_CONCAT(t.nome SEPARATOR ', ') FROM turma_alunos ta JOIN turmas t ON t.id = ta.turma_id
       WHERE ta.usuario_id = m.usuario_id AND t.org_id = m.org_id) AS turmas
     FROM membros m JOIN organizacoes o ON o.id = m.org_id WHERE m.usuario_id = ? ORDER BY o.nome",
    [$al['id']]
);
$escolas = todos('SELECT id, nome FROM organizacoes WHERE ativa = 1 ORDER BY nome');
$turmas = todos('SELECT t.id, t.nome, o.nome AS escola FROM turmas t JOIN organizacoes o ON o.id = t.org_id ORDER BY o.nome, t.nome');
cabecalho('Cadastro do aluno');
?>
<p class="pequeno"><a href="<?= e(url('admin_alunos')) ?>">← Alunos</a> · <a href="<?= e(url('aluno', ['id' => $al['id']])) ?>">Ver acompanhamento</a></p>
<h1>Cadastro: <?= e($al['nome']) ?></h1>
<?php if (valor('SELECT 1 FROM professores WHERE usuario_id = ?', [$al['id']])): ?>
  <p class="aviso alerta">Esta pessoa é professor(a). Competências, disponibilidade e dados de pagamento ficam no <a href="<?= e(url('perfil_professor', ['id' => $al['id']])) ?>">perfil de professor</a>.</p>
<?php endif ?>
<div class="linha cartao">
  <span>Login: <code><?= e(login_de($al['email'])) ?></code><?= valor('SELECT 1 FROM senhas_provisorias WHERE usuario_id = ?', [$al['id']]) ? ' <span class="etiqueta alerta">senha provisória</span>' : '' ?></span>
  <?= botao_acao('nova_senha_provisoria', 'Gerar nova senha provisória', ['usuario_id' => $al['id']], 'btn mini sec', 'Gerar uma nova senha? A senha atual deixa de funcionar.') ?>
</div>
<p class="suave pequeno">Cadastrado em <?= e(data_br($al['criado_em'])) ?><?= $d ? ' · atualizado em ' . e(data_br($d['atualizado_em'])) : '' ?></p>
<?php $res = resumo_aluno($al['id']); $ehEquipe = $al['admin'] || valor('SELECT 1 FROM professores WHERE usuario_id = ?', [$al['id']]) || valor("SELECT 1 FROM membros WHERE usuario_id = ? AND papel <> 'ALUNO'", [$al['id']]); ?>
<?php if (!$ehEquipe && ($res['matriculas'] || $res['escolas'] || $res['particulares'])): ?>
  <div class="cartao linha">
    <span><strong>O aluno cancelou?</strong> <span class="pequeno suave">Encerra matrículas, escolas, turmas e aulas particulares de uma vez. O histórico fica guardado.</span></span>
    <?= botao_acao('desligar_aluno', 'Desligar aluno', ['usuario_id' => $al['id']], 'btn mini perigo', 'Desligar ' . $al['nome'] . '? Todas as matrículas serão canceladas e ele sai das escolas, turmas e aulas particulares. O histórico e os certificados ficam guardados.') ?>
  </div>
<?php elseif (!$ehEquipe && ($d['fin_situacao'] ?? '') === 'CANCELADO'): ?>
  <p class="aviso alerta">Aluno desligado. Para voltar, é só matricular de novo abaixo.</p>
<?php endif ?>

<h2>Matrículas</h2>
<?php if (!$matriculas): ?><p class="suave">Nenhuma matrícula ainda.</p><?php else: ?>
<div class="cartao tabela-rolagem"><table>
  <thead><tr><th>Curso</th><th>Como entrou</th><th>Situação</th><th>Início</th><th>Até</th><th></th></tr></thead>
  <tbody><?php foreach ($matriculas as $m):
      $ativa = $m['status'] === 'ATIVO' && (!$m['fim'] || strtotime($m['fim']) > time()); ?>
    <tr><td><?= e($m['titulo']) ?></td>
      <td><?= e(ROTULO_ORIGEM[$m['origem']]) ?><?= $m['org'] ? ' (' . e($m['org']) . ')' : '' ?></td>
      <td><?= $ativa ? '<span class="etiqueta ok">Ativa</span>' : '<span class="etiqueta">Encerrada</span>' ?></td>
      <td><?= e(data_br($m['inicio'])) ?></td><td><?= $m['fim'] ? e(data_br($m['fim'])) : 'Sem prazo' ?></td>
      <td><?= $ativa ? botao_acao('cancelar_matricula', 'Cancelar', ['acesso_id' => $m['id']], 'btn mini perigo', 'Cancelar a matrícula em ' . $m['titulo'] . '? O histórico é mantido.') : '' ?></td></tr>
  <?php endforeach ?></tbody>
</table></div>
<?php endif ?>
<?php if ($cursos): ?>
<?= abrir_form('matricular_manual', 'cartao campos', ['usuario_id' => $al['id']]) ?>
  <label>Matricular no curso<select name="curso_id" required><option value="">Escolha…</option>
    <?php foreach ($cursos as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['titulo']) ?></option><?php endforeach ?></select></label>
  <label>Tipo<select name="origem"><option value="MANUAL">Matrícula (pagamento por fora)</option><option value="BOLSA">Bolsa / cortesia</option></select></label>
  <label>Acesso até (opcional)<input type="date" name="fim"></label>
  <div><button class="btn">Matricular</button></div>
</form>
<?php endif ?>

<h2>Escola e turma</h2>
<?php foreach ($escolasDele as $es): ?>
  <div class="linha cartao"><span><strong><?= e($es['nome']) ?></strong> — <?= e(ROTULO_PAPEL[$es['papel']]) ?><?= $es['turmas'] ? ' · ' . e($es['turmas']) : '' ?></span>
    <?= botao_acao('remover_escola_aluno', 'Tirar da escola', ['usuario_id' => $al['id'], 'org_id' => $es['org_id']], 'btn mini perigo', 'Tirar da escola? Os cursos que vinham dela serão encerrados.') ?></div>
<?php endforeach ?>
<?php if ($escolas): ?>
<?= abrir_form('adicionar_escola', 'cartao campos', ['usuario_id' => $al['id']]) ?>
  <label>Colocar na escola<select name="org_id" required><option value="">Escolha…</option><?php foreach ($escolas as $es): ?><option value="<?= e($es['id']) ?>"><?= e($es['nome']) ?></option><?php endforeach ?></select></label>
  <label>Turma (opcional)<select name="turma_id"><option value="">Sem turma</option><?php foreach ($turmas as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['escola'] . ' — ' . $t['nome']) ?></option><?php endforeach ?></select></label>
  <div><button class="btn sec">Adicionar</button></div>
</form>
<p class="pequeno suave">Ao entrar na escola, o aluno recebe os cursos da licença dela, se houver vaga.</p>
<?php endif ?>

<h2>Dados cadastrais</h2>
<?= abrir_form('salvar_aluno', 'pilha cartao', ['usuario_id' => $al['id']]) ?>
  <h3>Dados do aluno</h3>
  <div class="campos">
    <label>Nome completo<input name="nome" value="<?= e($al['nome']) ?>" required></label>
    <label>E-mail<?= tem_email_real($al['email']) ? '' : ' (opcional: hoje entra com o usuário)' ?><input name="email" type="email" value="<?= e(tem_email_real($al['email']) ? $al['email'] : '') ?>" <?= tem_email_real($al['email']) ? 'required' : '' ?>></label>
    <label>Telefone / WhatsApp<input name="telefone" type="tel" value="<?= $v('telefone') ?>"></label>
    <label>Data de nascimento<input name="nascimento" type="date" value="<?= e($al['nascimento'] ?? '') ?>"></label>
    <label>CPF do aluno<input name="cpf" inputmode="numeric" value="<?= e(formatar_doc($d['cpf'] ?? '')) ?>"></label>
  </div>
  <?= campos_endereco($d) ?>

  <fieldset class="pilha"><legend>Responsável</legend>
    <div class="campos">
      <label>Nome<input name="responsavel_nome" value="<?= e($al['responsavel_nome'] ?? '') ?>"></label>
      <label>E-mail<input name="responsavel_email" type="email" value="<?= e($al['responsavel_email'] ?? '') ?>"></label>
      <label>Telefone / WhatsApp<input name="responsavel_telefone" type="tel" value="<?= $v('responsavel_telefone') ?>"></label>
      <label>CPF<input name="responsavel_cpf" inputmode="numeric" value="<?= e(formatar_doc($d['responsavel_cpf'] ?? '')) ?>"></label>
    </div>
  </fieldset>

  <fieldset class="pilha"><legend>Financeiro</legend>
    <div class="campos">
      <label>Responsável financeiro<input name="fin_nome" value="<?= $v('fin_nome') ?>" placeholder="Quem paga"></label>
      <label>CPF do responsável financeiro<input name="fin_cpf" inputmode="numeric" value="<?= e(formatar_doc($d['fin_cpf'] ?? '')) ?>"></label>
      <label>E-mail para cobrança<input name="fin_email" type="email" value="<?= $v('fin_email') ?>"></label>
      <label>Telefone para cobrança<input name="fin_telefone" type="tel" value="<?= $v('fin_telefone') ?>"></label>
    </div>
    <label>Endereço de cobrança (se for diferente do endereço acima)<input name="fin_endereco" value="<?= $v('fin_endereco') ?>"></label>
    <?= campos_financeiro($d, 'Mensalidade') ?>
  </fieldset>
  <div><button class="btn">Salvar cadastro</button></div>
</form>
<p class="pequeno suave">Os dados financeiros e os CPFs só aparecem para a administração da plataforma.</p>
<?php if (!$ehEquipe): ?>
<details class="cartao zona-perigo">
  <summary>Excluir a conta e todos os dados (pedido da família / LGPD)</summary>
  <p>Isto apaga para sempre: cadastro, <?= $res['aulas'] ?> aula(s) concluída(s), <?= $res['entregas'] ?> projeto(s) enviado(s) com fotos, <?= $res['certificados'] ?> certificado(s)<?= $res['aulas_particulares'] ? ', ' . $res['aulas_particulares'] . ' registro(s) de aula particular (some também do histórico do professor)' : '' ?><?= $res['pagos'] ? ' e ' . $res['pagos'] . ' pagamento(s) registrado(s)' : '' ?>. <strong>Não tem volta.</strong></p>
  <p class="pequeno suave">Se o aluno só cancelou o curso, use <strong>Desligar aluno</strong>: o histórico fica guardado e ele pode voltar.</p>
  <?= abrir_form('excluir_aluno', 'pilha', ['usuario_id' => $al['id']]) ?>
    <label>Para confirmar, digite o nome completo: <strong><?= e($al['nome']) ?></strong><input name="confirmacao" autocomplete="off" required></label>
    <div><button class="btn perigo">Excluir definitivamente</button></div>
  </form>
</details>
<?php endif ?>
<?php rodape();
