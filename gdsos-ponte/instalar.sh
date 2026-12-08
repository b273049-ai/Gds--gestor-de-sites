#!/usr/bin/env bash
# Instala a ponte do GDSOS para o usuário atual (sem sudo para a ponte em si).
# Depois: abra sitegestor.com/admin/jarvis.php neste notebook e diga "parear notebook" + o código.
set -euo pipefail
cd "$(dirname "$0")"
command -v python3 >/dev/null || { echo "Precisa do python3 (sudo apt install python3)."; exit 1; }
mkdir -p "$HOME/.local/bin" "$HOME/.config/autostart"
install -m 755 gdsos-ponte "$HOME/.local/bin/gdsos-ponte"
cat > "$HOME/.config/autostart/gdsos-ponte.desktop" <<DESK
[Desktop Entry]
Type=Application
Name=GDSOS · ponte do Jarvis
Comment=Deixa o Jarvis do GDS controlar este notebook (só local)
Exec=$HOME/.local/bin/gdsos-ponte
X-GNOME-Autostart-enabled=true
NoDisplay=true
DESK
# programas que dão mais poderes ao Jarvis (opcionais; pergunta a senha do sudo)
if command -v apt-get >/dev/null && [ "${1:-}" != "--sem-extras" ]; then
  echo "Instalando ajudantes (brilho, música, print, notificações, janelas, ditado)…"
  sudo apt-get install -y brightnessctl playerctl gnome-screenshot libnotify-bin xdotool xclip >/dev/null || echo "Aviso: não instalei os extras; o resto funciona."
fi
pkill -f "$HOME/.local/bin/gdsos-ponte" 2>/dev/null || true
nohup "$HOME/.local/bin/gdsos-ponte" >/dev/null 2>&1 &
sleep 1
"$HOME/.local/bin/gdsos-ponte" estado
"$HOME/.local/bin/gdsos-ponte" parear
case ":$PATH:" in *":$HOME/.local/bin:"*) ;; *) echo "Dica: feche e abra o terminal para o comando gdsos-ponte funcionar direto.";; esac
