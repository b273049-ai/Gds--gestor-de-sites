# GDSOS · ponte do notebook para o Jarvis

Programa pequeno (Python 3, sem instalar nada além do que o Linux já tem) que deixa o **Jarvis do GDS controlar o
notebook pela voz**: abrir programas, sites e pastas, volume, brilho, print, bloquear a tela, Wi-Fi, Bluetooth,
modo noite, música, estado do aparelho, desligar e reiniciar.

## Instalar (uma vez, no notebook)
1. Copie a pasta `gdsos-ponte` para o notebook (pendrive ou download do zip) e abra o terminal dentro dela.
2. Rode: `./instalar.sh`
   - instala a ponte em `~/.local/bin/gdsos-ponte` e deixa ela abrindo sozinha quando você entra no sistema;
   - instala ajudantes opcionais (brilho, música, print, notificações) — pede a senha do `sudo`;
   - no fim aparece um **código de 6 números**.
3. No notebook, abra **sitegestor.com/admin/jarvis.php** e diga (ou escreva): **"parear notebook 123456"** (o seu
   código). Pronto: este navegador fica pareado.

Se o código passar de 5 minutos, gere outro: `gdsos-ponte parear`.

## O que dizer
- "Jarvis, abre o navegador / o terminal / os arquivos / a calculadora / as configurações"
- "abre o YouTube / o WhatsApp / o Gmail / o painel do GDS", "abre a pasta downloads"
- "volume em 40", "aumenta o volume", "silencia", "brilho em 70", "escurece a tela"
- "tira um print" (vai para Imagens/Prints), "bloqueia a tela", "apaga a tela"
- "liga o modo noite", "desliga o Wi-Fi", "liga o Bluetooth", "ativa o não perturbe"
- "pausa a música", "próxima música", "pesquisa preço de SSD"
- "como está o notebook?" (bateria, memória, disco, temperatura)
- "desliga o notebook", "reinicia o notebook", "esvazia a lixeira" — **sempre pergunta antes**
- "fecha o terminal", "mostra uma notificação: reunião em 10 minutos"
- **Qualquer programa instalado**: "abre o GIMP", "abre o OBS", "quais programas eu tenho?"
- **Janelas e abas**: "mostra a área de trabalho", "troca de janela", "maximiza", "tela cheia", "nova aba",
  "fecha a aba", "recarrega a página", "aumenta o zoom", "rola para baixo" (precisa do `xdotool`, sessão Xorg)
- **Ditado**: "digita bom dia, equipe" (escreve onde o cursor estiver) · "copia: chave pix 123" (área de transferência)
- "muta o microfone", "tema escuro", "modo economia", "modo desempenho"
- **Rotinas** (uma frase, várias ações): "modo trabalho", "modo foco", "modo reunião", "modo apresentação",
  "modo descanso", "modo fim do dia" — ou crie a sua: "cria a rotina chegada: abre o whatsapp, volume em 40 e
  minha agenda". Rotina não aceita desligar, apagar nem mexer em clientes.

## Segurança
- Escuta **só em 127.0.0.1** (nada de fora do notebook alcança).
- Só aceita a página do **sitegestor.com** e só com o **token do pareamento** (guardado aqui apenas como hash).
- Executa uma **lista fechada** de ações com comandos fixos — não existe "rodar comando qualquer".
- Desligar, reiniciar e lixeira exigem confirmação. 5 códigos errados invalidam o pareamento em andamento.
- `gdsos-ponte desparear` esquece todos os navegadores. `./desinstalar.sh` remove tudo.

## Comandos do terminal
`gdsos-ponte` (liga) · `gdsos-ponte parear` · `gdsos-ponte desparear` · `gdsos-ponte estado`

Funciona melhor em Linux com GNOME (Ubuntu, Zorin, Pop!_OS, Fedora). Em outros ambientes algumas ações
(modo noite, não perturbe) avisam que não são suportadas.
