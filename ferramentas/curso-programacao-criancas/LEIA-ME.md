# Curso de Programação para crianças

Gera `cursos/app/conteudo/5-programacao-para-criancas.json`, que aparece em **Administração → Cursos prontos**.

Para crianças de 7 a 11 anos (para 5 a 7 anos, o ScratchJr no tablet é uma boa porta de entrada).
Começa sem computador, passa pela programação em blocos com simuladores da plataforma e chega ao Scratch.

| Módulo | Aulas | Projeto |
|---|---|---|
| 1. Pensando como programador (sem computador) | 8 | Meu algoritmo do dia a dia |
| 2. Primeiros blocos: sequência e repetição | 8 | Desenho com repetição |
| 3. Scratch: personagens e eventos | 8 | Cartão animado |
| 4. Scratch: criando jogos | 8 | Jogo de pegar objetos |
| 5. Projeto final: meu jogo | 7 | Meu jogo |

Simuladores: `labirinto.html` (M2 A1–A2), `tartaruga.html` (M2 A3–A4, feito para este curso) e
`condicoes.html` (M4 A2). Cada aula segue o roteiro padrão (`aula_padrao` em `base.py`, copiado do
curso de Modelagem 3D).

```bash
python3 gerar.py ../../cursos/app/conteudo/5-programacao-para-criancas.json
```

Suba `versao` em `gerar.py` quando mudar a organização das aulas.
