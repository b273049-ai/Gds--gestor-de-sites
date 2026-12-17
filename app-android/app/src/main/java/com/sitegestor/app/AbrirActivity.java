package com.sitegestor.app;

import android.app.AlertDialog;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.widget.Toast;
import com.google.androidbrowserhelper.trusted.LauncherActivity;
import java.io.File;
import java.io.FileInputStream;

// Tela de abertura do app: é a LauncherActivity da biblioteca (abre o painel no Chrome em tela cheia), sem tela
// intermediária. Se o app fechou sozinho na última vez, antes de abrir mostra o erro para o dono mandar ao suporte.
public class AbrirActivity extends LauncherActivity {
    static final String URL_INICIO = "https://sitegestor.com/login.php?app=1";
    private String erro;

    @Override protected void onCreate(Bundle estado) {
        File f = new File(getFilesDir(), GdsApp.ARQUIVO_ERRO);
        if (estado == null && f.exists()) { erro = ler(f); f.delete(); }
        super.onCreate(estado);
        if (erro != null && !isFinishing()) mostrarErro();
    }

    @Override protected boolean shouldLaunchImmediately() {
        return erro == null && super.shouldLaunchImmediately();
    }

    private void mostrarErro() {
        final String texto = erro;
        new AlertDialog.Builder(this)
            .setTitle("O app fechou na última vez")
            .setMessage("Toque em \"Copiar erro\" e mande para o suporte do GDS (ou tire um print desta tela).\n\n" + texto)
            .setCancelable(false)
            .setPositiveButton("Copiar erro e abrir", (d, w) -> { copiar(texto); erro = null; launchTwa(); })
            .setNegativeButton("Abrir no navegador", (d, w) -> {
                copiar(texto);
                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(URL_INICIO)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)); } catch (Exception ignorado) { }
                finish();
            })
            .show();
    }

    private void copiar(String texto) {
        try {
            ClipboardManager cm = (ClipboardManager) getSystemService(Context.CLIPBOARD_SERVICE);
            cm.setPrimaryClip(ClipData.newPlainText("Erro do app GDS", texto));
            Toast.makeText(this, "Erro copiado", Toast.LENGTH_SHORT).show();
        } catch (Exception ignorado) { }
    }

    private static String ler(File f) {
        try (FileInputStream in = new FileInputStream(f)) {
            byte[] b = new byte[(int) Math.min(f.length(), 8000)];
            int n = in.read(b);
            return n > 0 ? new String(b, 0, n, "UTF-8") : "(vazio)";
        } catch (Exception e) { return "(não consegui ler o erro)"; }
    }
}
