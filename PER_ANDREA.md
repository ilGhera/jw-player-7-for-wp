VERDETTO: pronto dopo le mie correzioni

**Cosa cambia.** Nel blocco JW Player, pannello «Player», ci sono ora «Video title» e «Video description» (area di testo, attributo nuovo) per ogni sorgente: video e playlist della libreria JW e URL esterni. Si compilano da soli con i dati JW quando scegli un video o una playlist (anche incollando un ID) e restano modificabili. Per gli URL esterni la copertina si sceglie dalla libreria media di WordPress oppure con un URL, con anteprima e «Remove». La sorgente è sempre `jwppp_player_code`, quindi il risultato è identico a quello del riquadro:
- mp4 esterno (player cloud o self-hosted): titolo, descrizione e copertina vanno nel player e nei dati per i motori di ricerca;
- video o playlist JW: titolo e descrizione vanno solo nei dati per i motori di ricerca. Il player mostra quelli di JW e la copertina è quella di JW. Il riquadro fa lo stesso: per questi video tiene nascosti i campi.

**Cosa ha corretto la revisione.** Il lavoro era corretto. Ho solo aggiunto, sotto la descrizione dei video JW, una riga che spiega che titolo e descrizione modificati servono ai motori di ricerca e non cambiano ciò che mostra il player. Senza quella riga sembrerebbe un errore.

**Verificato.** Ho eseguito `php -l`, `node --check` e la validazione di block.json. Ho anche fatto una prova PHP che confronta l'output del riquadro con quello del blocco: setup e dati strutturati sono identici per mp4 esterno (player cloud e self-hosted) e per un video JW. L'unica differenza è che nel blocco la descrizione può andare a capo, mentre il campo del riquadro sta su una riga. Infine una prova dell'editor con WordPress simulato: campi, scelta dalla libreria, «Remove» e anteprima funzionano.
**Non verificato:** l'editor dentro un WordPress vero. Qui non ce n'è uno e non c'è un browser.

**La decisione che spetta a te.** Se mandare a JWX venerdì questa versione, dopo una prova di cinque minuti in un WordPress vero:
1. scegli un video JW e controlla che titolo e descrizione si compilino;
2. con un mp4 prova «Choose from media library» e poi «Remove»;
3. guarda la console del browser.

**Rischi.**
- I blocchi già inseriti non hanno la descrizione: la prendono solo scegliendo di nuovo il video. Finché non lo fai, i dati strutturati usano il riassunto dell'articolo, come prima.
- Le modifiche valgono anche per il free: block.json, editor.js, editor.css, jwppp-block.php e class-jwppp-block-rest.php, nessuna dentro le parti solo premium.
- Prima del rilascio togli questo file dal plugin, come per le note precedenti.
