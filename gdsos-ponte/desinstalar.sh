#!/usr/bin/env bash
pkill -f "$HOME/.local/bin/gdsos-ponte" 2>/dev/null || true
rm -f "$HOME/.local/bin/gdsos-ponte" "$HOME/.config/autostart/gdsos-ponte.desktop"
rm -rf "$HOME/.config/gdsos-ponte"
echo "Ponte do GDSOS removida."
