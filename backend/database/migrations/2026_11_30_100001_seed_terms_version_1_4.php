<?php

use App\Models\TermsVersion;
use Illuminate\Database\Migrations\Migration;

/**
 * Terms 1.4: rewritten for going live. Adds the minimum age, the late fee
 * with token debt, the reservation hold, the withdrawal of untouched token
 * packages and the open points from the legal review. Older versions stay in
 * place as history.
 */
return new class extends Migration
{
    public function up(): void
    {
        TermsVersion::updateOrCreate(
            ['version' => '1.4'],
            [
                'content' => <<<'TXT'
§1 Geltungsbereich
Diese Nutzungsbedingungen gelten für die Nutzung des Spieleverleihs und der dazugehörigen Onlineplattform des Vereins AUA – Alle.Unsere.Abenteuer – Verein zur Förderung des gemeinsamen Spielens.
Voraussetzung für das Ausleihen ist eine aktive ordentliche Mitgliedschaft (Vollmitgliedschaft) im Verein. Registrierung und Nutzung sind ab 18 Jahren möglich; das Mindestalter wird bei der Registrierung bestätigt.

§2 Mitgliedschaft und Mitgliedsbeitrag
Die Mitgliedschaft im Verein richtet sich nach den Vereinsstatuten. Dort sind insbesondere die Mitgliedsarten (ordentliche, außerordentliche und Ehrenmitglieder) sowie die Rechte und Pflichten der Mitglieder geregelt. Ehrenmitglieder werden vom Vorstand ernannt; eine Ernennung über die Onlineplattform ist nicht möglich. Über die Plattform werden Mitglieder als Vollmitglieder oder außerordentliche Mitglieder geführt.
Die Höhe des Mitgliedsbeitrags beschließt die Generalversammlung. Derzeit beträgt er 24,00 € pro Jahr. Der Beitrag wird online über einen Zahlungsdienstleister bezahlt. Die Mitgliedschaft wird nach erfolgreicher Zahlung aktiviert und gilt für zwölf Monate.
Eine Verlängerung ist frühestens drei Monate vor Ablauf sowie jederzeit nach Ablauf möglich. Bei einer Verlängerung vor Ablauf schließt der neue Zeitraum unmittelbar an den bestehenden an. Die Verlängerung erfolgt ausschließlich manuell; es gibt keine automatische Verlängerung oder Abbuchung.
Ist die Mitgliedschaft abgelaufen, können bis zur Verlängerung keine Spiele ausgeliehen oder reserviert und keine Ausleihen verlängert werden. Bereits ausgeliehene Spiele sind bis zum vereinbarten Rückgabedatum zurückzugeben.
Außerordentliche Mitglieder erhalten keine Bonus-Token und können keine Spiele ausleihen. Ein Wechsel zur Vollmitgliedschaft ist während einer aktiven Mitgliedschaft jederzeit möglich.

§3 Token und Token-Erwerb
Token sind vereinsinterne Guthabeneinheiten zur Nutzung des Spieleverleihs. Ein Token hat einen Wert von 0,50 €; bei größeren Paketen gibt es einen Preisvorteil. Derzeit stehen folgende Pakete zur Verfügung:
– 20 Token für 10,00 €
– 30 Token für 14,50 €
– 40 Token für 18,50 €
Entgeltlich erworbene Token verfallen nicht und sind nicht auf andere Mitglieder übertragbar. Gekaufte Token werden in der Reihenfolge ihres Erwerbs verbraucht, die ältesten zuerst.
Bei Ablauf der Mitgliedschaft bleibt das gekaufte Guthaben erhalten und kann nach einer Verlängerung wieder genutzt werden.
Eine Auszahlung von Token ist nur durch Widerruf eines Kaufs (§11), im Rahmen der Kündigung (§10), bei Einstellung des Verleihbetriebs (§13) oder aufgrund gesetzlicher Ansprüche möglich.

§4 Bonus-Token
Vollmitglieder erhalten mit jeder Zahlung des Mitgliedsbeitrags – beim Beitritt und bei jeder Verlängerung – sowie beim Wechsel von der außerordentlichen zur Vollmitgliedschaft Bonus-Token im Wert von derzeit 10,00 € (20 Token). Bonus-Token:
– verfallen zwölf Monate nach ihrer Gutschrift,
– werden bei der Ausleihe vor gekauften Token verbraucht, jene mit dem frühesten Ablaufdatum zuerst,
– sind nicht auf andere Mitglieder übertragbar,
– können nicht ausgezahlt oder erstattet werden.
Das jeweilige Ablaufdatum ist im Mitgliedskonto ersichtlich.

§5 Ausleihe und Leihgebühren
Spiele können über die Onlineplattform für 14 Tage ausgeliehen werden. Die Leihfrist beginnt mit dem im System festgelegten Abholtermin, unabhängig davon, ob das Spiel an diesem Tag tatsächlich abgeholt wird.
Die Leihgebühr richtet sich nach der Kategorie des Spiels, die sich insbesondere nach Neupreis und Umfang des Spielmaterials richtet. Derzeit gelten folgende Leihgebühren:
– kleines Spiel: 3 Token
– mittleres Spiel: 6 Token
– großes Spiel: 10 Token
– Spielepaket: 3 Token
Die jeweils gültige Leihgebühr wird vor Abschluss der Ausleihe angezeigt. Je nach Spiel, Wert und Zustand wird zusätzlich eine Kaution in Token blockiert; ihre Höhe wird ebenfalls vor Abschluss angezeigt.
Die Anzahl gleichzeitiger Ausleihen ist nicht begrenzt; dasselbe Spiel kann aber nur einmal zur gleichen Zeit ausgeliehen werden.
Eine gebuchte Ausleihe kann vom Mitglied nicht selbst storniert werden.

§6 Verlängerungen und Reservierungen
a) Verlängerungen
Eine Ausleihe kann im Mitgliedskonto bis zu zweimal um jeweils höchstens 14 Tage verlängert werden, sofern das Spiel nicht von einem anderen Mitglied reserviert ist und eine aktive Vollmitgliedschaft besteht. Die erste Verlängerung ist kostenlos, für die zweite werden derzeit 2 Token verrechnet. Danach ist eine weitere Ausleihe erst nach Rückgabe und erneuter Buchung möglich.
b) Reservierungen
Ausgeliehene Spiele können über die Onlineplattform reserviert werden. Für eine Reservierung wird derzeit 1 Token verrechnet. Die Gebühr wird beim Reservieren abgebucht und bei einer Stornierung durch das Mitglied nicht erstattet.
Wird ein Exemplar frei, wird das erste Mitglied auf der Warteliste per E-Mail benachrichtigt. Das Exemplar wird ab der Benachrichtigung 7 Tage für dieses Mitglied zurückgehalten und kann in dieser Zeit von niemand anderem ausgeliehen werden. Wird es innerhalb dieser Frist nicht ausgeliehen, verfällt die Reservierung ohne Erstattung der Gebühr und das Exemplar geht an das nächste Mitglied auf der Warteliste.
Mit der Ausleihe des reservierten Spiels ist die Reservierung erfüllt. Kann eine Reservierung aus Gründen, die beim Verein liegen, nicht erfüllt werden, wird die Reservierungsgebühr gutgeschrieben.

§7 Abholung und Rückgabe
Abholung und Rückgabe erfolgen an den vom Verein angebotenen Abhol- und Rückgabestellen zu den jeweils vereinbarten Terminen. Die Informationen dazu sind im Mitgliedskonto ersichtlich oder werden gesondert mitgeteilt.
Ausgeliehene Spiele sind an dem Abholort zurückzugeben, an dem sie abgeholt wurden; Pakete werden vollständig gemeinsam zurückgegeben. Bei persönlicher Abholung über einen Abholtermin kann das Spiel auch bei einem späteren Abholtermin am selben Ort oder an einem regulären Abholort zurückgegeben werden.
Die Rückgabe ist anschließend im Mitgliedskonto zu bestätigen. Erst mit dieser Bestätigung ist ersichtlich, dass das Spiel zur Prüfung bereitliegt; bis dahin gilt die Ausleihe als offen.
Wird ein für einen Abholtermin gebuchtes Spiel nicht abgeholt, wird die Ausleihe storniert; Leihgebühr und Kaution werden erstattet. Wird ein an einem regulären Abholort bereitgestelltes Spiel nicht oder verspätet abgeholt, bleibt die Leihfrist unverändert und die Leihgebühr wird nicht erstattet.
Die Spiele sind spätestens zum Rückgabedatum vollständig, sauber und ordnungsgemäß verpackt zurückzugeben. Der Verein prüft zurückgegebene Spiele in der Regel innerhalb von 14 Tagen auf Vollständigkeit und Zustand. Die Kaution wird nach der Prüfung freigegeben, sofern keine berechtigten Ersatzansprüche bestehen.

§8 Sorgfaltspflicht, Beschädigung, Verlust und Haftung
Die ausgeliehenen Spiele sind mit allen Bestandteilen sorgfältig und sachgemäß zu behandeln und insbesondere vor Feuchtigkeit, Verschmutzung und Beschädigung zu schützen.
Das Mitglied wird gebeten, die Spiele nach der Abholung auf Vollständigkeit und erkennbare Beschädigungen zu prüfen und Mängel zeitnah zu melden.
Gemeinsames Spielen mit anderen ist ausdrücklich erwünscht. Eine Weiterverleihung an Dritte ist nicht gestattet; das ausleihende Mitglied bleibt für die ordnungsgemäße Rückgabe verantwortlich.
Bei Beschädigung oder Verlust eines Spiels oder einzelner Bestandteile haftet das Mitglied nach den gesetzlichen Bestimmungen. Besteht eine Ersatzpflicht, sind die Kosten für Reparatur oder Ersatz der Bestandteile zu tragen; ist das nicht möglich oder wirtschaftlich nicht sinnvoll, der Zeitwert des Spiels. Normale Gebrauchsspuren sind keine ersatzpflichtige Beschädigung.
Die blockierte Kaution kann zur Deckung berechtigter Ersatzansprüche ganz oder teilweise einbehalten werden. Übersteigen die Ersatzkosten die Kaution, kann der Differenzbetrag in Rechnung gestellt werden.

§9 Verspätete Rückgabe und Sperre
Wird ein Spiel nicht bis zum Rückgabedatum zurückgegeben, werden derzeit 3 Token pro angefangener Woche der Überschreitung verrechnet, bis die Rückgabe im Mitgliedskonto bestätigt ist. Die Verspätungsgebühr entbindet nicht von der Pflicht zur Rückgabe.
Die Gebühr wird vom freien Token-Guthaben abgebucht; als Kaution blockierte Token werden dafür nicht verwendet. Reicht das freie Guthaben nicht aus, bleibt der Rest als offene Gebühr bestehen und wird automatisch mit den nächsten verfügbaren Token verrechnet, etwa aus einem Kauf, einer Bonus-Gutschrift oder einer freigegebenen Kaution. Solange eine Gebühr offen ist, sind keine neuen Ausleihen, Reservierungen und Verlängerungen möglich.
Bei ausstehenden Rückgaben, offenen Forderungen oder wiederholten bzw. schwerwiegenden Verstößen gegen diese Nutzungsbedingungen kann der Verein nach vorheriger Information des Mitglieds weitere Ausleihen, Reservierungen und Verlängerungen vorübergehend sperren. Die Regelungen der Vereinsstatuten hinsichtlich der Mitgliedschaft bleiben unberührt.

§10 Kündigung und Rückerstattung von Token
Die Mitgliedschaft kann im Mitgliedskonto gekündigt werden, sofern keine Spiele oder Pakete ausgeliehen sind, keine Kaution blockiert ist und keine Verspätungsgebühr offen ist. Die Kündigung wird sofort wirksam. Bestehende Verpflichtungen, insbesondere offene Forderungen, bleiben auch nach Beendigung der Mitgliedschaft bestehen.
Eine freiwillige Kündigung begründet keinen Anspruch auf anteilige Rückerstattung des Mitgliedsbeitrags. Gesetzliche Ansprüche bleiben unberührt.
Verbleibende entgeltlich erworbene Token werden zu dem Preis erstattet, zu dem sie erworben wurden, sofern ihr Kauf mindestens 30 Tage zurückliegt. Token, deren Kauf bei der Kündigung weniger als 30 Tage zurückliegt, werden nicht erstattet; bis dahin besteht für unverbrauchte Pakete das Widerrufsrecht nach §11. Geschenkte Token, Bonus-Token und sonstige unentgeltlich erhaltene Token werden nicht erstattet.
Von der Erstattung wird eine Bearbeitungsgebühr von derzeit 2,00 € abgezogen, höchstens jedoch der Erstattungsbetrag.
Mit Beendigung der Mitgliedschaft verfallen alle nicht erstatteten Token sowie alle Bonus-Token, und offene Reservierungen werden aufgehoben.
Vor Abschluss der Kündigung wird angezeigt, wie viele Token und welcher Betrag erstattet werden. Für die Rücküberweisung sind Kontoinhaber bzw. Kontoinhaberin und IBAN anzugeben. Die Überweisung wird vom Verein manuell veranlasst, spätestens innerhalb von 30 Tagen nach der Kündigung.

§11 Widerruf eines Token-Kaufs und gesetzliche Rechte
Ein Token-Kauf kann innerhalb von 14 Tagen ab dem Kauf im Mitgliedskonto widerrufen werden, solange aus dem gekauften Paket noch kein Token verwendet wurde und die Token des Pakets nicht als Kaution blockiert sind. Die Token werden dabei aus dem Guthaben entfernt und der volle Kaufpreis wird ohne Bearbeitungsgebühr auf das ursprünglich verwendete Zahlungsmittel zurückerstattet, spätestens innerhalb von 14 Tagen.
Wurde aus dem Paket bereits ein Token verwendet, ist eine Erstattung nur im Rahmen der Kündigung nach §10 möglich.
Gesetzliche Rücktrittsrechte, Gewährleistungsansprüche und sonstige zwingende Verbraucherrechte bleiben von diesen Nutzungsbedingungen unberührt. Soweit ein gesetzliches Rücktrittsrecht besteht, gelten die gesetzlichen Bestimmungen; die Regelungen zur freiwilligen Kündigung nach §10 schränken diese nicht ein.

§12 Änderungen der Gebühren und Nutzungsbedingungen
Die jeweils gültigen Leih-, Reservierungs-, Verlängerungs- und Verspätungsgebühren sowie die Preise der Token-Pakete werden auf der Onlineplattform bekannt gegeben. Änderungen gelten nur für zukünftige Buchungen und Käufe; bereits abgeschlossene Ausleihen und Käufe bleiben unberührt.
Änderungen der Nutzungsbedingungen werden den Mitgliedern in geeigneter Form bekannt gegeben. Soweit für Änderungen bestehender Vertragsverhältnisse eine Zustimmung erforderlich ist, wird diese gesondert eingeholt.

§13 Einstellung des Spieleverleihs
Wird der Spieleverleih dauerhaft eingestellt, werden vorhandene entgeltlich erworbene Token zu ihrem ursprünglichen Kaufpreis erstattet, ohne Bearbeitungsgebühr und unabhängig davon, wie lange ihr Kauf zurückliegt. Gesetzliche Ansprüche bleiben unberührt.

§14 Datenschutz
Die Verarbeitung personenbezogener Daten erfolgt gemäß den geltenden datenschutzrechtlichen Bestimmungen und der Datenschutzerklärung des Vereins, die auf der Onlineplattform abrufbar ist.

AUA – Alle.Unsere.Abenteuer – Verein zur Förderung des gemeinsamen Spielens
www.alle-unsere-abenteuer.at · alle.unsere.abenteuer@gmail.com
Zuletzt aktualisiert: November 2026
TXT,
                'published_at' => now()->addSeconds(4),
            ]
        );
    }

    public function down(): void
    {
        TermsVersion::where('version', '1.4')->delete();
    }
};
