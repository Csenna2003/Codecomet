<?php
$m = um('SELECT * FROM mensagens WHERE id = ?', [(int) get('id')]);
if (!$m || !$m['arquivo']) nao_encontrado();
$t = get('t');
if ($t !== '') { $v = vinculo_por_token($t); $ok = $v && $v['id'] === $m['particular_id']; }
else { $u = exigir_usuario(); $v = vinculo_conversa($m['particular_id']); $ok = $v && papel_conversa($u, $v); }
if (!$ok) nao_encontrado();
$caminho = pasta_arquivos() . '/' . basename($m['arquivo']);
if (!is_file($caminho)) nao_encontrado();
while (ob_get_level()) ob_end_clean();
$tipo = @getimagesize($caminho)['mime'] ?? 'image/jpeg';
header('Content-Type: ' . (str_starts_with($tipo, 'image/') ? $tipo : 'application/octet-stream'));
header('Content-Length: ' . filesize($caminho));
header('Cache-Control: private, max-age=86400');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
readfile($caminho);
exit;
