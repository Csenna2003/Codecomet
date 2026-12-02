"""Gera o pacote do curso de Programação para crianças para a plataforma.

    python3 gerar.py ../../cursos/app/conteudo/5-programacao-para-criancas.json

Começa sem computador, passa pela programação em blocos (simuladores do labirinto e da
tartaruga, Hora do Código) e chega ao Scratch, terminando com um jogo criado pela criança.
Mesmo formato dos outros cursos prontos (aula_padrao em base.py).
"""
import json, re, sys
from m1 import M1
from m2 import M2
from m3 import M3
from m4 import M4
from m5 import M5

MODULOS = [M1, M2, M3, M4, M5]

CURSO = {
    'slug': 'programacao-para-criancas',
    'titulo': 'Programação para crianças: dos blocos aos jogos',
    'descricao': 'Curso de programação para crianças de 7 a 11 anos que começa sem computador e com programação em blocos: '
                 'algoritmos, sequência, repetição e depuração com simuladores do labirinto e da tartaruga, depois o Scratch '
                 '(personagens, eventos, condições, variáveis) e um jogo criado pela própria criança. Para 5 a 7 anos, o ScratchJr (tablet) é uma boa porta de entrada.',
    'nivel': 'INICIANTE',
    # Suba a versão quando mudar a organização das aulas (o admin vê "Atualizar para a versão nova").
    'versao': 1,
    'carga_horaria': round(sum(a['duracao_min'] for m in MODULOS for a in m['aulas']) / 60),
    'modulos': MODULOS,
}

def conferir(curso):
    """Pega erros de autoria antes de gerar: campos vazios, quiz inválido, projeto sem rubrica."""
    erros = []
    for mi, m in enumerate(curso['modulos'], 1):
        projetos = [a for a in m['aulas'] if a.get('exercicio')]
        if len(projetos) != 1: erros.append(f'Módulo {mi}: precisa de exatamente um projeto')
        for a in m['aulas']:
            onde = f"M{mi} {a['titulo']}"
            if len(a['conteudo']) < (60 if a['tipo'] == 'QUIZ' else 200): erros.append(f'{onde}: texto curto demais')
            for t in (a['conteudo'], a.get('notas', ''), (a.get('exercicio') or {}).get('enunciado', '')):
                # rótulo sem nada depois (seguido de outro rótulo, de título ou do fim), "Rótulo: ." ou título vazio
                if (re.search(r'\*\*[^*\n]+:\*\*[ \t]*(?:\n\s*)*(?=\*\*[^*\n]+:\*\*|##|\Z)', t)
                        or re.search(r':\s*\.(\s|$)|^##\s*$|^\[\[[^\]]+\]\]\s*$', t, re.M)):
                    erros.append(f'{onde}: campo vazio')
            if a['tipo'] == 'QUIZ' and len(a.get('quiz', [])) < 5: erros.append(f'{onde}: quiz com menos de 5 perguntas')
            if a.get('exercicio') and len(a['exercicio']['rubrica']) < 4: erros.append(f'{onde}: rubrica curta')
    if erros: raise SystemExit('\n'.join(erros))

if __name__ == '__main__':
    conferir(CURSO)
    json.dump(CURSO, open(sys.argv[1], 'w'), ensure_ascii=False, indent=1)
    aulas = [a for m in MODULOS for a in m['aulas']]
    print(f"{CURSO['titulo']}: {len(MODULOS)} módulos, {len(aulas)} aulas, "
          f"{sum(a['duracao_min'] for a in aulas) / 60:.1f} h de aula, "
          f"{sum(1 for a in aulas if a['tipo'] == 'QUIZ')} quizzes, "
          f"{sum(1 for a in aulas if a.get('exercicio'))} projetos, "
          f"{sum(1 for a in aulas if a.get('notas'))} aulas com notas do professor")
