package com.sitegestor.app;

import android.app.Application;
import android.os.Build;
import java.io.File;
import java.io.FileOutputStream;
import java.io.PrintWriter;
import java.io.StringWriter;

// Guarda o motivo de qualquer fechamento inesperado em files/ultimo_erro.txt. Na próxima abertura,
// a InicioActivity mostra o erro ao dono (com botão de copiar) e oferece abrir o GDS no navegador.
// Nada sai do aparelho sozinho.
public class GdsApp extends Application {
    static final String ARQUIVO_ERRO = "ultimo_erro.txt";

    @Override public void onCreate() {
        super.onCreate();
        final Thread.UncaughtExceptionHandler padrao = Thread.getDefaultUncaughtExceptionHandler();
        Thread.setDefaultUncaughtExceptionHandler((thread, erro) -> {
            try {
                StringWriter sw = new StringWriter();
                erro.printStackTrace(new PrintWriter(sw));
                String texto = "App " + BuildConfig.VERSION_NAME + " · Android " + Build.VERSION.RELEASE + " (API " + Build.VERSION.SDK_INT + ") · "
                        + Build.MANUFACTURER + " " + Build.MODEL + "\n" + sw;
                if (texto.length() > 6000) texto = texto.substring(0, 6000);
                try (FileOutputStream out = new FileOutputStream(new File(getFilesDir(), ARQUIVO_ERRO))) { out.write(texto.getBytes("UTF-8")); }
            } catch (Throwable ignorado) { }
            if (padrao != null) padrao.uncaughtException(thread, erro);
        });
    }
}
