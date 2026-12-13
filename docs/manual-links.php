<?php
/**
 * Handbuch · Kapitel „Download-Links“ – Erweiterung „members“ (Extension::docs('manual'), nach „Bilder & Dateien“).
 */
?>
  <p class="lead">Mit Download-Links geben Sie Dateien aus der Mediathek an Personen weiter, die kein Konto haben – etwa Pressefotos
    für eine Redaktion, Logos für Partner oder Unterlagen für Kunden. Die Empfänger bekommen einen persönlichen Link, der bis zu einem
    Datum gilt und den Sie jederzeit zurückziehen können.</p>
  <p>Die Funktion gehört zur Erweiterung „Mitgliederbereich“. Die Administration schaltet sie unter <b>Administration → Funktionen &amp;
    Erweiterungen</b> ein (Funktion „Download-Links“) und gibt das Recht „Download-Links … anlegen und verwalten“ an die Rollen, die
    Dateien weitergeben sollen.</p>
  <ol class="doc-steps">
    <li><b>Dateien wählen:</b> In der Mediathek eine oder mehrere Dateien auswählen (<kbd>⌘</kbd>/<kbd>Strg</kbd>+Klick). Rechts erscheint
      <b>Download-Link für … Dateien</b>; alternativ per Rechtsklick <b>Download-Link erstellen …</b>.</li>
    <li><b>Angaben:</b> Titel (sehen die Empfänger als Überschrift), Name und E-Mail-Adresse der Empfänger, gültig bis und eine kurze
      Nachricht. Mit Häkchen schickt Studio den Link gleich per E-Mail – sonst kopieren Sie ihn und versenden ihn selbst.</li>
    <li><b>Später ergänzen:</b> Weitere Dateien wählen und <b>Zu bestehendem Link hinzufügen</b> – der Link bleibt derselbe.</li>
  </ol>
  <p>Ein blauer Punkt in der Mediathek zeigt, dass eine Datei in einem aktiven Download-Link steckt; rechts unter
    <b>Download-Links</b> steht, in welchem.</p>
  <h3 id="download-links-verwalten">Links verwalten</h3>
  <p>Unter <b>Download-Links</b> (Menü bzw. Seitenleiste der Mediathek) stehen alle Links – aktiv, abgelaufen oder widerrufen – mit
    der Zahl der Downloads. Je Link können Sie:</p>
  <table class="doc-table">
    <tr><th>Was</th><th>So geht es</th></tr>
    <tr><td>Dateien ändern</td><td><b>Dateien hinzufügen</b> öffnet die Mediathek; das × entfernt eine Datei aus dem Link (nicht aus der Mediathek).</td></tr>
    <tr><td>Downloads begrenzen</td><td><b>Downloads je Datei</b>: danach ist die Datei über diesen Link nicht mehr erhältlich (0 = unbegrenzt).</td></tr>
    <tr><td>ZIP</td><td><b>Alle Dateien als ZIP anbieten</b> – praktisch bei vielen Fotos.</td></tr>
    <tr><td>Nutzungshinweis</td><td>Text zu erlaubter Nutzung und Bildnachweis; mit <b>Vor dem Download bestätigen lassen</b> müssen Empfänger ihn erst bestätigen. Eine Vorgabe für neue Links legen Sie unter <b>Vorgaben für neue Links</b> fest.</td></tr>
    <tr><td>Prüfen</td><td><b>Wie Empfänger ansehen</b> öffnet die Seite so, wie die Empfänger sie sehen.</td></tr>
    <tr><td>Zurückziehen</td><td><b>Widerrufen</b> sperrt den Link sofort; <b>Wieder aktivieren</b> gibt ihn erneut frei. <b>Neuen Link erzeugen</b> macht den bisherigen ungültig – etwa wenn er weitergegeben wurde.</td></tr>
    <tr><td>Nachsehen</td><td><b>Letzte Abrufe</b> zeigt, wann welche Datei geladen wurde (ohne Personendaten).</td></tr>
  </table>
  <p class="doc-note">Ist bei einer Datei ein Datum für die Nutzungsrechte eingetragen und abgelaufen, weist der Link darauf hin. Der
    Bildnachweis (Feld „Credit“ der Datei) erscheint auf der Download-Seite.</p>
