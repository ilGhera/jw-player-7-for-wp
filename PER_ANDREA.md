VERDETTO: pronto dopo le mie correzioni (solo la versione premium: la parte free e i pacchetti di prova non sono su questa macchina e restano da recuperare e verificare)

**Cosa cambia per chi usa il blocco (premium)**
- Coi player della dashboard JW il blocco ora passa al player `width: "100%"` e il rapporto d'aspetto scelto nella barra laterale. La larghezza la decide il contenitore (max-width). Meta box e shortcode non cambiano.
- La libreria del player viene caricata una sola volta per pagina per ogni libreria diversa (blocchi, shortcode e meta box). Fa eccezione la sequenza A, B, A: lì A viene ricaricata, perché B sostituisce `window.jwplayer`.
- Ogni player della pagina ha un id univoco: la seconda istanza dello stesso video prende `_2`. Con la posizione «solo shortcode» il meta box non rende più nulla.
- Dal ramo base: segreto di firma URL v2 (se vuoto si usa quello v1), attesa dopo il 429, tag annunci non più cancellati, capitoli del blocco tramite URL firmato, ID playlist incollato riconosciuto come playlist.

**Cosa ha corretto la revisione**
- `includes/jwppp-player-code.php`, `jwppp_player_instance_id()`: anche i rendering scartati (head, estratti) consumavano gli id. Nella pagina il player diventava `jwppp-video-11_3` invece di `jwppp-video-11`, e CSS o JS dei siti che puntano all'id vecchio smettevano di funzionare. Ora quei rendering non prendono l'id. Commit `eb3c2ec`.

**Ho rivisto anche i 4 commit del ramo base**
- Endpoint dei capitoli: HMAC con `hash_equals`, input limitato e filtrato, titoli con escaping nel WebVTT.
- 429 e tag annunci: corretti.
- Escaping nel setup JS dei valori del blocco: corretto.

**L'unica decisione tua**: se mandare a JWX venerdì solo la premium o aspettare la free. Il ramo free non esiste. La patch e gli zip `-beta2` del lavoro precedente erano in `.tmp/consegna/` su un'altra macchina e qui non ci sono, quindi non li ho potuti né rivedere né provare.

**Rischi**
- Firma URL v2: non ho potuto verificare che JW accetti il «URL signing secret» v2 con l'algoritmo md5 delle firme v1. Va provato col segreto vero; se il campo resta vuoto, tutto funziona come prima.
- Libreria una volta per pagina: se un plugin rende il contenuto dopo il `<head>` e poi lo butta via (per esempio per calcolare il tempo di lettura), il player vero può perdere la libreria e non partire. Il caso della head e quello degli estratti sono già gestiti. Da provare sul sito di prova coi plugin abituali.
- Le prove le ho fatte su un WordPress finto che carica il codice vero, non nel browser.
