#!/usr/bin/env bash
# Compacta todos os .mp4 de uma pasta para o Claude Code conseguir editar (Termux, Linux ou Mac).
# Uso:  bash compactar-videos.sh [pasta-dos-videos]     (sem pasta = pasta atual)
# Resultado: pasta "compactados" ao lado dos originais. Os originais NÃO são apagados.
# Qualidade: no máximo 1920 px no lado maior (1080p), 30 fps, H.264, áudio AAC.
# Mantém vertical/horizontal e não aumenta vídeo menor. Rodar de novo pula o que já foi feito.
set -u
PASTA="${1:-.}"
SAIDA="$PASTA/compactados"
CRF="${CRF:-26}"              # 23 = mais qualidade e maior; 28 = menor
command -v ffmpeg >/dev/null || { echo "Instale o ffmpeg primeiro (Termux: pkg install ffmpeg)."; exit 1; }
mkdir -p "$SAIDA"
shopt -s nullglob nocaseglob
arquivos=("$PASTA"/*.mp4)
[ ${#arquivos[@]} -eq 0 ] && { echo "Nenhum .mp4 em $PASTA"; exit 1; }
total=${#arquivos[@]}; n=0; falhas=0
for v in "${arquivos[@]}"; do
  n=$((n+1)); nome="$(basename "$v")"; dest="$SAIDA/${nome%.*}.mp4"
  if [ -s "$dest" ]; then echo "[$n/$total] já feito: $nome"; continue; fi
  echo "[$n/$total] compactando: $nome ($(du -h "$v" | cut -f1))…"
  if ffmpeg -hide_banner -loglevel error -stats -nostdin -y -i "$v" \
      -vf "scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,fps=30" \
      -c:v libx264 -preset veryfast -crf "$CRF" -pix_fmt yuv420p \
      -c:a aac -b:a 128k -movflags +faststart "$dest.tmp.mp4"; then
    mv "$dest.tmp.mp4" "$dest"
    echo "   ok: $(du -h "$v" | cut -f1) → $(du -h "$dest" | cut -f1)"
  else
    rm -f "$dest.tmp.mp4"; falhas=$((falhas+1)); echo "   ERRO em $nome (o original continua intacto)"
  fi
done
echo "Pronto: $((total-falhas)) de $total em $SAIDA"
