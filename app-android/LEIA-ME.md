# App Android do GDS

O app é um **Trusted Web Activity (TWA)**: abre o painel `https://sitegestor.com` no motor do Chrome do celular,
em tela cheia, sem barra de endereço. Tudo o que muda no painel aparece no app na hora, sem publicar versão nova.
Microfone (Jarvis por voz) e notificações funcionam como no Chrome. Sem Chrome no aparelho, ele abre numa WebView.

- Pacote: `com.sitegestor.app` · Android 7 ou mais novo · abre em `/login.php?app=1`
  ("Manter conectado neste aparelho" já vem marcado).
- Ícone, nome e cores: `app/build.gradle`, `app/src/main/res/`.
- Verificação de dono: `gds/.well-known/assetlinks.json` (no ar em `https://sitegestor.com/.well-known/assetlinks.json`)
  com a impressão SHA-256 da chave que assina o app. Sem ele o app funciona, mas mostra a barra de endereço.

## Instalar no celular (APK)
1. Mande o `gds-app-X.apk` para o celular (WhatsApp para você mesmo, Drive ou cabo).
2. Toque no arquivo. O Android pede para **permitir instalar apps desta fonte**: permita só para o app que abriu
   o arquivo (Arquivos, Chrome ou WhatsApp).
3. Instale e abra o **GDS**. Entre uma vez; ele fica conectado por 30 dias (renovando a cada uso).

## Publicar na Play Store (AAB)
1. Conta de desenvolvedor no Google Play Console (taxa única de US$ 25).
2. Criar app → enviar o `gds-app-X.aab` (Produção ou Teste interno).
3. Ative a **Assinatura de apps do Google Play** (padrão). O Google passa a assinar o app com a chave dele:
   copie a "impressão digital do certificado SHA-256" em *Configuração → Integridade do app* e acrescente na lista
   `sha256_cert_fingerprints` do `gds/.well-known/assetlinks.json` (mantendo a atual) e publique esse arquivo.
4. Ficha da loja: ícone 512 (`gds/assets/img/app/icone-512.png`), capturas de tela e a política de privacidade
   (`https://sitegestor.com/privacidade.php`).

## Se o app fechar sozinho (desde a 1.0.2)
O app guarda o motivo no próprio aparelho e, na próxima abertura, mostra a tela "O app fechou na última vez" com o
erro, um botão para copiar e outro para abrir o GDS no navegador. Mande o texto (ou um print) para o suporte. Nada é
enviado sozinho para fora do celular.

## Testes do app
`./gradlew testReleaseUnitTest` abre o app num Android simulado (Robolectric): pelo ícone, com e sem navegador,
por link, no modo reserva (WebView), a imagem de abertura e a tela de erro. Se o Maven Central recusar downloads
(erro 429), rode com um script de init que use o espelho `https://maven-central.storage-download.googleapis.com/maven2/`.

## Gerar versão nova
Só precisa quando mudar ícone, nome, cores ou o endereço inicial (o conteúdo vem do site).
1. Aumente `versionCode` e `versionName` em `app/build.gradle`.
2. `GDS_APP_KEYSTORE=... GDS_APP_KEYSTORE_SENHA=... ANDROID_HOME=... ./gerar.sh`
   (precisa de Java 17+ e do Android SDK com a plataforma 36).
3. Use **sempre a mesma chave** (`gds-app.jks`). Guarde a chave e a senha em lugar seguro, fora do Git.
