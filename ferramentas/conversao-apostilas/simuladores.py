"""Liga os simuladores da plataforma (cursos/simuladores/) às aulas dos cursos de Robótica e de Programação.

Rode depois dos conversores (robotica.py, programacao.py): eles geram os pacotes sem simulador.

    python3 simuladores.py ../../cursos/app/conteudo

Também grava app/conteudo/correcoes/2026-12-simuladores.json, para que o botão "Atualizar textos"
coloque os simuladores nos cursos que já foram importados (sem mexer em progresso nem em aulas editadas).
"""
import json, os, sys

LIGACOES = {
    '1-robotica-e-programacao.json': [
        (1, 'Algoritmos: sequência', 'labirinto'),
        (1, 'Componentes: chave, resistor e LED', 'lei-de-ohm'),
        (1, 'Repetição (laços)', 'labirinto'),
        (1, 'Condição (se / senão)', 'condicoes'),
        (2, 'Lei de Ohm e resistores', 'lei-de-ohm'),
        (2, 'Saída PWM', 'pwm'),
        (3, 'Sensor ultrassônico', 'ultrassonico'),
    ],
    '2-curso-de-programacao.json': [
        (1, 'Sequência de comandos', 'labirinto'),
        (1, 'Repetição (laços)', 'labirinto'),
        (1, 'Condições (se / senão)', 'condicoes'),
        (2, 'Condições: if, elif e else', 'condicoes'),
        (2, 'Laço for e range', 'range'),
        (3, 'Listas e laços', 'range'),
        (5, 'Saídas: LEDs, buzzer e display', 'lei-de-ohm'),
        (5, 'Decisões com limiares', 'ultrassonico'),
    ],
}

def main(pasta):
    correcoes = []
    for arq, ligs in LIGACOES.items():
        caminho = os.path.join(pasta, arq)
        d = json.load(open(caminho))
        for mod, trecho, sim in ligs:
            aulas = [a for a in d['modulos'][mod - 1]['aulas'] if a['titulo'].endswith('· ' + trecho)]
            if len(aulas) != 1: raise SystemExit(f'{arq}: módulo {mod}, aula "{trecho}" encontrada {len(aulas)} vezes')
            a = aulas[0]; url = f'simuladores/{sim}.html'
            if not os.path.exists(os.path.join(pasta, '..', '..', url)): raise SystemExit(f'simulador inexistente: {url}')
            a['simulador_url'] = url
            if a['tipo'] == 'TEXTO': a['tipo'] = 'SIMULADOR'
            correcoes.append({'slug': d['slug'], 'campo': 'simulador', 'aula': a['titulo'], 'depois': url})
        json.dump(d, open(caminho, 'w'), ensure_ascii=False, indent=1)
        print(arq, len(ligs), 'aulas com simulador')
    saida = os.path.join(pasta, 'correcoes', '2026-12-simuladores.json')
    json.dump({'descricao': 'Simuladores da plataforma nas aulas de Robótica e Programação', 'correcoes': correcoes},
              open(saida, 'w'), ensure_ascii=False, indent=1)
    print(len(correcoes), 'ligações ->', saida)

if __name__ == '__main__':
    main(sys.argv[1])
