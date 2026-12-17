package com.sitegestor.app;

import static org.robolectric.Shadows.shadowOf;

import android.app.Activity;
import android.content.ComponentName;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.net.Uri;
import androidx.test.core.app.ApplicationProvider;
import com.google.androidbrowserhelper.trusted.LauncherActivity;
import com.google.androidbrowserhelper.trusted.WebViewFallbackActivity;
import org.junit.Test;
import org.junit.runner.RunWith;
import org.robolectric.Robolectric;
import org.robolectric.RobolectricTestRunner;
import org.robolectric.annotation.Config;
import org.robolectric.shadows.ShadowPackageManager;

// Abre o app como o celular abre e falha se alguma tela travar na abertura.
@RunWith(RobolectricTestRunner.class)
@Config(sdk = 36)
public class AberturaTest {
    // A biblioteca conta numa variável estática quantas telas de abertura estão vivas e fecha a nova se já houver
    // uma. Os testes não destroem as telas, então o contador é zerado antes de cada um (no celular ele volta sozinho).
    @org.junit.Before public void zerarContador() throws Exception {
        java.lang.reflect.Field f = LauncherActivity.class.getDeclaredField("sLauncherActivitiesAlive");
        f.setAccessible(true); f.setInt(null, 0);
    }
    private void instalarNavegador(String pacote) {
        PackageManager pm = ApplicationProvider.getApplicationContext().getPackageManager();
        ShadowPackageManager s = shadowOf(pm);
        PackageInfo pi = new PackageInfo(); pi.packageName = pacote; pi.versionName = "131.0"; pi.versionCode = 131;
        pi.applicationInfo = new android.content.pm.ApplicationInfo(); pi.applicationInfo.packageName = pacote; pi.applicationInfo.enabled = true;
        s.installPackage(pi);
        ComponentName srv = new ComponentName(pacote, pacote + ".CustomTabsService");
        s.addServiceIfNotPresent(srv);
        IntentFilter fs = new IntentFilter("android.support.customtabs.action.CustomTabsService"); fs.addCategory("androidx.browser.trusted.category.TrustedWebActivities"); fs.addCategory("androidx.browser.trusted.category.WebShareTargetV2"); fs.addCategory("androidx.browser.trusted.category.ImmersiveMode"); fs.addCategory("androidx.browser.trusted.category.TrustedWebActivitySplashScreensV1");
        try { s.addIntentFilterForService(srv, fs); } catch (Exception e) { throw new RuntimeException(e); }
        ComponentName act = new ComponentName(pacote, pacote + ".Main");
        s.addActivityIfNotPresent(act);
        IntentFilter fa = new IntentFilter(Intent.ACTION_VIEW); fa.addCategory(Intent.CATEGORY_BROWSABLE); fa.addCategory(Intent.CATEGORY_DEFAULT); fa.addDataScheme("https");
        try { s.addIntentFilterForActivity(act, fa); } catch (Exception e) { throw new RuntimeException(e); }
    }
    private Intent icone() { return new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER).setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_RESET_TASK_IF_NEEDED); }

    @Test public void abrePeloIconeSemNavegador() { Robolectric.buildActivity(AbrirActivity.class, icone()).setup(); }
    @Test public void abrePeloIconeComChrome() { instalarNavegador("com.android.chrome"); Robolectric.buildActivity(AbrirActivity.class, icone()).setup(); }
    @Test public void abrePeloIconeComSamsungInternet() { instalarNavegador("com.sec.android.app.sbrowser"); Robolectric.buildActivity(AbrirActivity.class, icone()).setup(); }
    @Test public void abreDepoisDeInstalar() { instalarNavegador("com.android.chrome"); Robolectric.buildActivity(AbrirActivity.class, new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER)).setup(); }
    @Test public void abrePeloLink() { instalarNavegador("com.android.chrome"); Robolectric.buildActivity(AbrirActivity.class, new Intent(Intent.ACTION_VIEW, Uri.parse("https://sitegestor.com/admin/jarvis.php"))).setup(); }
    @Test public void abreModoReservaSemChrome() {
        Intent i = new Intent().putExtra("com.google.browser.examples.twawebviewfallback.WebViewFallbackActivity.LAUNCH_URL", Uri.parse("https://sitegestor.com/login.php?app=1"));
        Robolectric.buildActivity(WebViewFallbackActivity.class, i).setup();
    }

    // Chrome de mentira que aceita a conexão e tudo o que o app pede (sessão, splash, validação)
    static class ChromeFalso extends android.support.customtabs.ICustomTabsService.Stub {
        public boolean warmup(long f) { return true; }
        public boolean newSession(android.support.customtabs.ICustomTabsCallback c) { return true; }
        public boolean newSessionWithExtras(android.support.customtabs.ICustomTabsCallback c, android.os.Bundle b) { return true; }
        public boolean mayLaunchUrl(android.support.customtabs.ICustomTabsCallback c, Uri u, android.os.Bundle b, java.util.List<android.os.Bundle> l) { return true; }
        public void prefetch(android.support.customtabs.ICustomTabsCallback c, Uri u, android.os.Bundle b) {}
        public void prefetchWithMultipleUrls(android.support.customtabs.ICustomTabsCallback c, java.util.List<Uri> u, android.os.Bundle b) {}
        public android.os.Bundle extraCommand(String s, android.os.Bundle b) { return null; }
        public boolean updateVisuals(android.support.customtabs.ICustomTabsCallback c, android.os.Bundle b) { return true; }
        public boolean requestPostMessageChannel(android.support.customtabs.ICustomTabsCallback c, Uri u) { return true; }
        public boolean requestPostMessageChannelWithExtras(android.support.customtabs.ICustomTabsCallback c, Uri u, android.os.Bundle b) { return true; }
        public int postMessage(android.support.customtabs.ICustomTabsCallback c, String m, android.os.Bundle b) { return 0; }
        public boolean validateRelationship(android.support.customtabs.ICustomTabsCallback c, int r, Uri u, android.os.Bundle b) { return true; }
        public boolean receiveFile(android.support.customtabs.ICustomTabsCallback c, Uri u, int p, android.os.Bundle b) { return true; }
        public boolean isEngagementSignalsApiAvailable(android.support.customtabs.ICustomTabsCallback c, android.os.Bundle b) { return false; }
        public boolean setEngagementSignalsCallback(android.support.customtabs.ICustomTabsCallback c, android.os.IBinder i, android.os.Bundle b) { return false; }
        public boolean newAuthTabSession(android.support.customtabs.IAuthTabCallback c, android.os.Bundle b) { return false; }
        public int getInterfaceVersion() { return 2; }
    }
    private void conectar(String pacote) {
        android.app.Application app = ApplicationProvider.getApplicationContext();
        shadowOf(app).setComponentNameAndServiceForBindService(new ComponentName(pacote, pacote + ".CustomTabsService"), new ChromeFalso());
    }
    @Test public void abreELancaNoChrome() {
        instalarNavegador("com.android.chrome"); conectar("com.android.chrome");
        org.robolectric.android.controller.ActivityController<AbrirActivity> c = Robolectric.buildActivity(AbrirActivity.class, icone()).setup();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        org.robolectric.shadows.ShadowLooper.runUiThreadTasksIncludingDelayedTasks();
        Intent lancado = shadowOf(c.get()).getNextStartedActivity();
        if (lancado == null) lancado = shadowOf((android.app.Application) ApplicationProvider.getApplicationContext()).getNextStartedActivity();
        if (lancado == null) throw new AssertionError("não lançou o Chrome");
        System.out.println("LANCOU: " + lancado + " pkg=" + lancado.getPackage() + " data=" + lancado.getData());
    }

    @Test public void provedorDaImagemDeAbertura() throws Exception {
        android.content.Context ctx = ApplicationProvider.getApplicationContext();
        android.content.pm.ActivityInfo ai = ctx.getPackageManager().getActivityInfo(new ComponentName(ctx, AbrirActivity.class), PackageManager.GET_META_DATA);
        String autoridade = ai.metaData.getString("android.support.customtabs.trusted.FILE_PROVIDER_AUTHORITY");
        String url = ai.metaData.getString("android.support.customtabs.trusted.DEFAULT_URL");
        System.out.println("AUTORIDADE=" + autoridade + " URL=" + url);
        java.io.File dir = new java.io.File(ctx.getFilesDir(), "twa_splash"); dir.mkdir();
        java.io.File f = new java.io.File(dir, "splash_image.png"); new java.io.FileOutputStream(f).close();
        Uri u = androidx.core.content.FileProvider.getUriForFile(ctx, autoridade, f);
        System.out.println("URI=" + u);
    }

    @Test public void aberturaNormalLancaSemTelaIntermediaria() {
        instalarNavegador("com.android.chrome"); conectar("com.android.chrome");
        org.robolectric.android.controller.ActivityController<AbrirActivity> c = Robolectric.buildActivity(AbrirActivity.class, icone()).setup();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        org.robolectric.shadows.ShadowLooper.runUiThreadTasksIncludingDelayedTasks();
        Intent prox = shadowOf(c.get()).getNextStartedActivity();
        if (prox == null) prox = shadowOf((android.app.Application) ApplicationProvider.getApplicationContext()).getNextStartedActivity();
        if (prox == null) throw new AssertionError("não abriu nada");
        if (AbrirActivity.class.getName().equals(prox.getComponent() == null ? "" : prox.getComponent().getClassName())) throw new AssertionError("reabriu a si mesma (laço): " + prox);
        if (org.robolectric.shadows.ShadowDialog.getLatestDialog() != null) throw new AssertionError("mostrou aviso sem ter erro");
    }
    @Test public void depoisDeFecharMostraOErroAntesDeAbrir() throws Exception {
        android.content.Context ctx = ApplicationProvider.getApplicationContext();
        java.io.FileOutputStream o = new java.io.FileOutputStream(new java.io.File(ctx.getFilesDir(), GdsApp.ARQUIVO_ERRO));
        o.write("java.lang.IllegalStateException: teste".getBytes()); o.close();
        org.robolectric.android.controller.ActivityController<AbrirActivity> c = Robolectric.buildActivity(AbrirActivity.class, icone()).setup();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        android.app.AlertDialog d = (android.app.AlertDialog) org.robolectric.shadows.ShadowDialog.getLatestDialog();
        if (d == null || !d.isShowing()) throw new AssertionError("não mostrou o erro");
        if (shadowOf(c.get()).getNextStartedActivity() != null) throw new AssertionError("abriu antes de o dono ver o erro");
        if (new java.io.File(ctx.getFilesDir(), GdsApp.ARQUIVO_ERRO).exists()) throw new AssertionError("o erro ficou guardado");
        d.getButton(android.content.DialogInterface.BUTTON_POSITIVE).performClick();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        if (shadowOf(c.get()).getNextStartedActivity() == null) throw new AssertionError("não abriu depois de copiar");
    }
    @Test public void depoisDeFecharPodeAbrirNoNavegador() throws Exception {
        android.content.Context ctx = ApplicationProvider.getApplicationContext();
        java.io.FileOutputStream o = new java.io.FileOutputStream(new java.io.File(ctx.getFilesDir(), GdsApp.ARQUIVO_ERRO));
        o.write("erro".getBytes()); o.close();
        org.robolectric.android.controller.ActivityController<AbrirActivity> c = Robolectric.buildActivity(AbrirActivity.class, icone()).setup();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        ((android.app.AlertDialog) org.robolectric.shadows.ShadowDialog.getLatestDialog()).getButton(android.content.DialogInterface.BUTTON_NEGATIVE).performClick();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        Intent nav = shadowOf(c.get()).getNextStartedActivity();
        if (nav == null || !Intent.ACTION_VIEW.equals(nav.getAction()) || !"https://sitegestor.com/login.php?app=1".equals(String.valueOf(nav.getData()))) throw new AssertionError("não abriu no navegador: " + nav);
        if (!c.get().isFinishing()) throw new AssertionError("ficou aberto");
    }
    @Test public void guardaOErroQuandoOAppFecha() {
        android.content.Context ctx = ApplicationProvider.getApplicationContext();
        Thread.UncaughtExceptionHandler h = Thread.getDefaultUncaughtExceptionHandler();
        Thread.setDefaultUncaughtExceptionHandler((t, e) -> {});
        new GdsApp() { { attachBaseContext(ctx); } }.onCreate();
        Thread.getDefaultUncaughtExceptionHandler().uncaughtException(Thread.currentThread(), new IllegalStateException("quebrou"));
        Thread.setDefaultUncaughtExceptionHandler(h);
        java.io.File f = new java.io.File(ctx.getFilesDir(), GdsApp.ARQUIVO_ERRO);
        if (!f.exists()) throw new AssertionError("não guardou o erro");
    }

    // A abertura liga o atalho "Configurações do site" (ManageDataLauncherActivity). No celular, ligar um componente que
    // não está no manifesto derruba o app (erro da 1.0.2 no Android 17); o simulador não confere, então o teste confere.
    @Test public void componentesQueAAberturaLigaEstaoNoManifesto() throws Exception {
        instalarNavegador("com.android.chrome"); conectar("com.android.chrome");
        android.content.Context ctx = ApplicationProvider.getApplicationContext();
        Robolectric.buildActivity(AbrirActivity.class, icone()).setup();
        org.robolectric.shadows.ShadowLooper.idleMainLooper();
        ComponentName cn = new ComponentName(ctx, com.google.androidbrowserhelper.trusted.ManageDataLauncherActivity.class);
        try { ctx.getPackageManager().getActivityInfo(cn, PackageManager.GET_META_DATA | PackageManager.MATCH_DISABLED_COMPONENTS); }
        catch (PackageManager.NameNotFoundException e) { throw new AssertionError("ManageDataLauncherActivity não está no manifesto"); }
        android.content.pm.ApplicationInfo ai = ctx.getApplicationInfo();
        if (!cn.getClassName().equals(ai.manageSpaceActivityName)) throw new AssertionError("manageSpaceActivity não aponta para ManageDataLauncherActivity");
    }
}
