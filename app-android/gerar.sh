#!/usr/bin/env bash
# Gera o app Android do GDS (APK para instalar direto + AAB para a Play Store), assinado.
# Uso: GDS_APP_KEYSTORE=/caminho/gds-app.jks GDS_APP_KEYSTORE_SENHA='...' ANDROID_HOME=/caminho/android-sdk ./gerar.sh
# A chave (gds-app.jks) e a senha NUNCA entram no Git. Perdeu a chave = não dá para atualizar o mesmo app fora da
# Play Store (na Play Store, com a "Assinatura de apps do Google Play", a chave de envio pode ser trocada).
# Para lançar versão nova: aumente versionCode e versionName em app/build.gradle.
set -euo pipefail
cd "$(dirname "$0")"
: "${GDS_APP_KEYSTORE:?informe GDS_APP_KEYSTORE}" "${GDS_APP_KEYSTORE_SENHA:?informe GDS_APP_KEYSTORE_SENHA}" "${ANDROID_HOME:?informe ANDROID_HOME}"
./gradlew --no-daemon assembleRelease bundleRelease
mkdir -p ../entregas
V=$(grep -oE "versionName '[^']+'" app/build.gradle | cut -d"'" -f2)
cp app/build/outputs/apk/release/app-release.apk "../entregas/gds-app-$V.apk"
cp app/build/outputs/bundle/release/app-release.aab "../entregas/gds-app-$V.aab"
echo "Pronto: entregas/gds-app-$V.apk e entregas/gds-app-$V.aab"
