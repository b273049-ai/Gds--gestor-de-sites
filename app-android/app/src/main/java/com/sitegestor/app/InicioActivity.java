package com.sitegestor.app;

import android.app.Activity;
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

// Porta de entrada do app. Normalmente só repassa para a tela do Chrome (LauncherActivity) na hora.
// Se o app fechou sozinho na última vez, mostra o erro para o dono mandar ao suporte e deixa abrir no navegador.
public class InicioActivity extends Activity {
    static final String URL_INICIO = "https://sitegestor.com/login.php?app=1";

    @Override protected void onCreate(Bundle estado) {
        super.onCreate(estado);
        File f = new File(getFilesDir(), GdsApp.ARQUIVO_ERRO);
        if (!f.exists()) { abrir(); return; }
        String erro = ler(f);
        f.delete();
        new AlertDialog.Builder(this)
            .setTitle("O app fechou na última vez")
            .setMessage("Toque em \"Copiar erro\" e mande para o suporte do GDS (ou tire um print desta tela).\n\n" + erro)
            .setCancelable(false)
            .setPositiveButton("Copiar erro e abrir", (d, w) -> { copiar(erro); abrir(); })
            .setNegativeButton("Abrir no navegador", (d, w) -> {
                copiar(erro);
                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(URL_INICIO)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)); } catch (Exception ignorado) { }
                finish();
            })
            .show();
    }

    private void abrir() {
        Intent i = new Intent(this, LauncherActivity.class);
        if (getIntent() != null) { i.setAction(getIntent().getAction()); i.setData(getIntent().getData()); }
        startActivity(i);
        finish();
        overridePendingTransition(0, 0);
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
