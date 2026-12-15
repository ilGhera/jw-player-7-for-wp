VERDETTO: pronto

**Cosa cambia.** Il free (2.3.15, versione e changelog invariati) riceve il blocco editor "JW Player": ricerca di video e playlist nella libreria JW, ID o URL incollato, mp4 esterno con immagine, formato e larghezza, autostart/muto/ripetizione. Il blocco usa lo stesso codice player di shortcode e meta box. Il meta box mostra un avviso se l'articolo usa già il blocco. Tre commit sopra 69888c4 (df076d4, 93842d4, 9ba3131).

**Cosa ha controllato la revisione (nessuna correzione necessaria).**
- I file del blocco sono quelli della premium aggiornata (2195c05) meno capitoli, carosello, annunci, scelta del player, firma degli URL. Non c'è traccia di Plugin Update Checker né di ilghera-notice, e non resta nessun marcatore PREMIUM.
- Le funzioni di appoggio (id unici, formato del blocco, dati espliciti del blocco) sono identiche a quelle della premium. Anche lo stile compatto dei pulsanti dell'avviso c'è.
- La libreria una volta per pagina nel free non serve: il free non stampa mai la libreria nel contenuto, la mette in coda una sola volta nell'head (`jwppp_add_header_code`).
- Prove rifatte con il codice vero su un WordPress simulato (senza rete né credenziali):
  - shortcode `[jwp-video]`/`[jw7-video]`/`[jwplayer]`, player aggiunto al contenuto e meta box: HTML identico al ramo free in 10 scenari;
  - render del blocco con video, playlist, playlist abbinata all'articolo, ID playlist incollato (una sola richiesta pubblica alla CDN, poi in cache) e mp4 esterno con libreria cloud e con player self-hosted;
  - valori manomessi scartati, id unici (`_2`, `_3`), nessun dato del blocco che finisce nello shortcode successivo.
- `php -l` e `node --check` sono a posto.

**La decisione che spetta ad Andrea.** Mandare a JWX venerdì questa versione, dopo una prova a mano in un WordPress vero: apri l'editor, cerca con le credenziali JW, inserisci il blocco, guarda l'anteprima e la pagina pubblica. Né io né il lavoro precedente abbiamo potuto aprire il blocco in Gutenberg.

**Rischi.**
- L'interfaccia nell'editor è stata provata solo come sintassi, non a schermo.
- Per le playlist il dato `thumbnailUrl` punta a un'immagine che non esiste. È lo stesso comportamento che lo shortcode del free ha già.
- Con il player self-hosted il setup contiene `logo` vuoto. Anche questo c'era già nello shortcode.
