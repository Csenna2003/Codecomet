<?php
// Gráficos em SVG gerados no servidor: sem bibliotecas, funcionam na impressão e em qualquer hospedagem.
// Paleta categórica validada (ordem fixa, nunca reciclada) e um só eixo por gráfico.

const SERIES_CORES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
const GRAF_TEXTO = '#5b6578';
const GRAF_GRADE = '#e6ebf2';

/** Passo "redondo" para o eixo (1, 2, 5, 10, 20, 50...). */
function passo_eixo(float $max, int $linhas = 4): float
{
    if ($max <= 0) return 1;
    $bruto = $max / $linhas; $pot = 10 ** floor(log10($bruto));
    foreach ([1, 2, 5, 10] as $m) if ($m * $pot >= $bruto) return $m * $pot;
    return 10 * $pot;
}

function numero_br(float $v, int $casas = 0): string
{
    return number_format($v, $casas, ',', '.');
}

/** Retângulo com cantos de 4px só na ponta do dado (em cima); a base fica reta, apoiada no eixo. */
function barra_path(float $x, float $y, float $w, float $h, bool $arredonda): string
{
    if ($h <= 0) return '';
    $r = $arredonda ? min(4, $w / 2, $h) : 0;
    $b = $y + $h;
    return sprintf('M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
        $x, $b, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $b);
}

/**
 * Barras verticais, uma ou várias séries empilhadas.
 * $categorias: rótulos do eixo X. $series: [['nome' => ..., 'valores' => [...]], ...] (cor pela ordem).
 */
function grafico_barras(string $titulo, array $categorias, array $series, string $unidade = '', int $altura = 230, int $largura = 720): string
{
    $W = $largura; $H = $altura; $esq = 44; $dir = 8; $topo = 10; $base = 30;
    $n = max(1, count($categorias)); $pw = $W - $esq - $dir; $ph = $H - $topo - $base;
    $totais = array_fill(0, $n, 0);
    foreach ($series as $s) foreach ($s['valores'] as $i => $v) $totais[$i] += $v;
    $passo = max(1, passo_eixo(max($totais ?: [0]))); // contagens: passo inteiro
    $max = $passo * max(1, ceil(max($totais ?: [0]) / $passo));
    $y = fn($v) => $topo + $ph - $v / $max * $ph;
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="grafico" role="img" aria-label="' . e($titulo) . '" preserveAspectRatio="xMidYMid meet">';
    for ($v = 0; $v <= $max + 1e-9; $v += $passo) {
        $yy = $y($v);
        $svg .= sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>', $esq, $W - $dir, $yy, $yy, $v == 0 ? '#c9d2dc' : GRAF_GRADE);
        $svg .= sprintf('<text x="%d" y="%.1f" text-anchor="end" font-size="11" fill="%s">%s</text>', $esq - 6, $yy + 4, GRAF_TEXTO, numero_br($v));
    }
    $banda = $pw / $n; $bw = max(2, min(48, $banda - 2)); $cada = (int) ceil($n / max(4, floor($W / 60)));
    foreach ($categorias as $i => $cat) {
        $x = $esq + $i * $banda + ($banda - $bw) / 2;
        $partes = []; $acum = 0; $marcas = '';
        $visiveis = array_keys(array_filter($series, fn($s) => ($s['valores'][$i] ?? 0) > 0));
        $ultima = $visiveis ? end($visiveis) : null;
        foreach ($series as $k => $s) {
            $v = $s['valores'][$i] ?? 0;
            if ($v <= 0) continue;
            $y1 = $y($acum + $v); $y0 = $y($acum); $acum += $v;
            // 2px de "superfície" entre segmentos empilhados
            $gap = count($series) > 1 && $k !== $ultima ? 2 : 0;
            $marcas .= '<path d="' . barra_path($x, $y1 + $gap, $bw, $y0 - $y1 - $gap, $k === $ultima) . '" fill="' . SERIES_CORES[$k % 8] . '"/>';
            $partes[] = (count($series) > 1 ? $s['nome'] . ': ' : '') . numero_br($v) . ($unidade ? ' ' . $unidade : '');
        }
        $dica = ($cat['dica'] ?? $cat['rotulo']) . ' — ' . ($partes ? implode(' · ', $partes) : '0' . ($unidade ? ' ' . $unidade : ''));
        $svg .= '<g class="marca" tabindex="0" data-dica="' . e($dica) . '"><rect x="' . round($esq + $i * $banda, 1) . '" y="' . $topo . '" width="' . round($banda, 1) . '" height="' . $ph . '" fill="transparent"/>' . $marcas . '</g>';
        if ($i % $cada === 0) $svg .= sprintf('<text x="%.1f" y="%d" text-anchor="middle" font-size="11" fill="%s">%s</text>', $x + $bw / 2, $H - 10, GRAF_TEXTO, e($cat['rotulo']));
    }
    return $svg . '</svg>';
}

/** Barras horizontais com o valor escrito ao lado (poucas barras: funil, rankings). */
function grafico_horizontal(string $titulo, array $itens, int $cor = 0, int $largura = 720): string
{
    $W = $largura; $lin = 34; $H = max(1, count($itens)) * $lin + 6; $esq = (int) min(190, $W * 0.36); $dir = 70;
    $max = max(array_column($itens, 'valor') ?: [0]) ?: 1;
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="grafico" role="img" aria-label="' . e($titulo) . '">';
    foreach ($itens as $i => $it) {
        $y = 4 + $i * $lin; $w = ($W - $esq - $dir) * $it['valor'] / $max; $h = $lin - 12;
        $r = min(4, $w / 2, $h / 2);
        $path = $w > 0 ? sprintf('M%d %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%dZ',
            $esq, $y, $esq + $w - $r, $esq + $w, $y, $esq + $w, $y + $r, $y + $h - $r, $esq + $w, $y + $h, $esq + $w - $r, $y + $h, $esq) : '';
        $svg .= '<g class="marca" tabindex="0" data-dica="' . e($it['rotulo'] . ' — ' . ($it['dica'] ?? numero_br($it['valor']))) . '">'
            . '<rect x="0" y="' . ($y - 4) . '" width="' . $W . '" height="' . $lin . '" fill="transparent"/>'
            . sprintf('<text x="%d" y="%.1f" text-anchor="end" font-size="13" fill="#1b2333">%s</text>', $esq - 10, $y + $h / 2 + 4, e($it['rotulo']))
            . ($path ? '<path d="' . $path . '" fill="' . SERIES_CORES[$cor] . '"/>' : '')
            . sprintf('<text x="%.1f" y="%.1f" font-size="13" font-weight="600" fill="#1b2333">%s</text>', $esq + $w + 8, $y + $h / 2 + 4, e($it['texto'] ?? numero_br($it['valor'])))
            . '</g>';
    }
    return $svg . '</svg>';
}

/** Legenda (sempre presente com 2 ou mais séries). */
function legenda(array $nomes): string
{
    $h = '<p class="legenda-grafico">';
    foreach ($nomes as $k => $n) $h .= '<span><i style="background:' . SERIES_CORES[$k % 8] . '"></i>' . e($n) . '</span>';
    return $h . '</p>';
}

/** Tabela com os mesmos números do gráfico (para quem não enxerga cores e para copiar). */
function tabela_do_grafico(array $categorias, array $series, string $rotuloCat = 'Período'): string
{
    $h = '<details class="ver-tabela"><summary>Ver em tabela</summary><div class="tabela-rolagem"><table><thead><tr><th>' . e($rotuloCat) . '</th>';
    foreach ($series as $s) $h .= '<th>' . e($s['nome']) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($categorias as $i => $c) {
        $h .= '<tr><td>' . e($c['dica'] ?? $c['rotulo']) . '</td>';
        foreach ($series as $s) $h .= '<td>' . numero_br($s['valores'][$i] ?? 0) . '</td>';
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div></details>';
}
