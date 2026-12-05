<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Languages configuration for the block_smartedu_m2 plugin (Hungarian).
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['aimodel'] = 'Adja meg az MI-szolgáltató modelljét';
$string['aimodel:example'] = 'Érdeklődjön az MI-szolgáltatójánál, hogy a legfrissebb elérhető stabil verziót használja. Példák: mistral-small-4, gemini-3.5-flash-lite, gpt-oss-120b.';
$string['aiprovider'] = 'Válassza ki az MI-szolgáltatót';
$string['aiprovidererror'] = 'Hiba történt az MI-szolgáltatás használata közben. Kérjük, próbálja újra néhány perc múlva. Ha a probléma továbbra is fennáll, forduljon az ügyfélszolgálathoz.';
$string['apikey'] = 'Adja meg az MI-szolgáltató API-kulcsát';
$string['apiurl'] = 'Adja meg az MI-szolgáltató API URL-jét (helyi)';
$string['apiurl:example'] = 'http://localhost:11434/api/chat';
$string['contentpreparing'] = 'MI tartalom előkészítése folyamatban. Ütemezett feladat állítja elő, ezért kérjük, nézzen vissza néhány perc múlva.';
$string['enablecache'] = 'Promptgyorsítótár engedélyezése';
$string['generatemindmap'] = 'Gondolattérkép generálása';
$string['generatestudyguide'] = 'Tanulási útmutató generálása';
$string['internalerror'] = 'Belső rendszerhiba.';
$string['invalidaiprovider'] = 'Az MI-szolgáltató nem támogatott.';
$string['invalidtypefile'] = 'Az erőforrás típusa nem támogatott.';
$string['mindmap:title'] = 'Gondolattérkép';
$string['nocontentgenerated'] = 'Nem készült tartalom. Kérjük, ellenőrizze a blokk beállításait.';
$string['noresources'] = 'Ehhez a kurzushoz nem érhetők el <a href="https://github.com/dired-ufla/moodle-block_smartedu_m2/blob/main/file-formats.md" target="_blank">kompatibilis fájlok</a>.';
$string['nquestions'] = 'Kérdések száma';
$string['pathtopdftotext'] = 'A pdftotext elérési útja';
$string['pathtopdftotext_desc'] = 'A pdftotext program teljes elérési útja, pl. /usr/bin/pdftotext. Ha üres, a /usr/bin/pdftotext beállítást használja; ha az nem érhető el, a PHP-értelmező lép a helyére.';
$string['pdfengine'] = 'PDF-motor';
$string['pdfengine_desc'] = 'A PDF-fájlok szövegének kinyerési módja. A Poppler (pdftotext) gyorsabb és jobban kezeli az ékezetes karaktereket, de telepíteni kell a szerverre (poppler-utils csomag). A PHP-értelmező semmit sem igényel, de egyes PDF-eknél hibázik.';
$string['pdfengine_poppler'] = 'Poppler (pdftotext)';
$string['pdfengine_smalot'] = 'PHP-értelmező (smalot/pdfparser)';
$string['pdfheading'] = 'PDF-szövegkinyerés';
$string['pluginname'] = 'SmartEdu – Intelligens tanulás';
$string['privacy:metadata'] = 'A SmartEdu blokk csak a meglévő kurzusadatokat jeleníti meg.';
$string['prompt:detailedsummary'] = 'FONTOS: A teljes választ {$language} nyelven írja meg.

Az alábbi lecke tartalma alapján írjon részletes, legfeljebb 30 mondatos összefoglalót, amely egy egyetemi hallgató számára kiemeli és elmagyarázza a tárgyalt főbb fogalmakat.
Az összefoglalót egyszerű szövegként, formázás nélkül adja vissza.

<content>
{$a}
</content>

<language_enforcement>
A teljes kimenetnek {$language} nyelven KELL lennie. SOHA ne fordítsa le a tartalmat más nyelvre.
</language_enforcement>';
$string['prompt:forum'] = 'FONTOS: A teljes választ {$language} nyelven írja meg.
Az alábbi fórumbeszélgetések alapján írjon egyszerű, legfeljebb 10 mondatos összefoglalókat az egyes beszélgetések tartalmáról.
Az összefoglalókat JSON formátumban adja vissza, a következő példa szerint:
{"summaries": [{"name": "A fórumbeszélgetés címe", "content": "A beszélgetéshez tartozó fórumüzenetek"}]}
Fórumbeszélgetések:
{$a}

<language_enforcement>
A teljes kimenetnek {$language} nyelven KELL lennie. SOHA ne fordítsa le a tartalmat más nyelvre.
</language_enforcement>';
$string['prompt:mindmap'] = 'FONTOS: A teljes választ {$language} nyelven írja meg.
Az alábbi lecke tartalma alapján készítsen gondolattérképet a lecke főbb fogalmairól.
A gondolattérképet olyan JSON formátumban adja vissza, amelyet a MindElixir JavaScript-könyvtár helyesen be tud olvasni, a következő példa szerint:
{"nodeData": {"id": "root", "topic": "root", "children": [{"id": "sub1", "topic": "sub1", "children": [{"id": "sub2", "topic": "sub2"}]}]}}

<content>
{$a}
</content>

<language_enforcement>
A teljes kimenetnek {$language} nyelven KELL lennie (az összes csomópont-témát is beleértve). SOHA ne fordítsa le a tartalmat más nyelvre.
</language_enforcement>';
$string['prompt:quizz'] = 'FONTOS: A kérdéseket, a válaszlehetőségeket és a visszajelzéseket {$language} nyelven írja meg.

Az alábbi lecke tartalma alapján készítsen {$a->numquestions} feleletválasztós kérdést, 4 válaszlehetőséggel (A, B, C, D), amelyek közül csak egy helyes.
Minden válaszlehetőséghez adjon rövid magyarázatot arról, miért helyes vagy helytelen, anélkül, hogy a magyarázat elé odaírná a „Helyes” vagy „Helytelen” szót.

A kérdéseket JSON formátumban adja vissza, a következő példa szerint:
{
    "questions": [
        {
            "question": "A kérdés szövege",
            "options": {
                "A": "Az A válaszlehetőség szövege",
                "B": "A B válaszlehetőség szövege",
                "C": "A C válaszlehetőség szövege",
                "D": "A D válaszlehetőség szövege"
            },
            "feedbacks": {
                "A": "Az A válaszlehetőség magyarázata",
                "B": "A B válaszlehetőség magyarázata",
                "C": "A C válaszlehetőség magyarázata",
                "D": "A D válaszlehetőség magyarázata"
            },
            "correct_option": "A helyes válaszlehetőség betűjele"
        }
    ]
}

<content>
{$a->classcontent}
</content>

<language_enforcement>
1. A kimenet nyelvének {$language} KELL lennie.
2. A kérdéseket, a válaszlehetőségeket és a visszajelzéseket teljes egészében ezen a nyelven készítse el.
3. SOHA ne fordítsa le a forrásanyagot más nyelvre.
</language_enforcement>';
$string['prompt:simplesummary'] = 'FONTOS: A teljes választ {$language} nyelven írja meg.

Az alábbi lecke tartalma alapján írjon egyszerű, legfeljebb 10 mondatos összefoglalót, amely egy egyetemi hallgató számára tárgyilagosan és érthetően kiemeli a tárgyalt főbb fogalmakat.
Az összefoglalót egyszerű szövegként, formázás nélkül adja vissza.

<content>
{$a}
</content>

<language_enforcement>
A teljes kimenetnek {$language} nyelven KELL lennie. SOHA ne fordítsa le a tartalmat más nyelvre.
</language_enforcement>';
$string['prompt:studyscript'] = 'FONTOS: A teljes választ {$language} nyelven írja meg.

Az alábbi lecke tartalma alapján írjon tanulási útmutatót ehhez a leckéhez, amely tartalmazza:
- a fő témát,
- a szöveg célkitűzéseit,
- hogy mely témaköröket szükséges elsajátítani,
- hogy mit kell tudnia a hallgatónak a szöveg elolvasása után.

A tanulási útmutatót HTML formátumban adja vissza, a címekhez az <h5> címkét, a felsorolásokhoz az <ul> címkét használva.

<content>
{$a}
</content>

<language_enforcement>
A teljes kimenetnek {$language} nyelven KELL lennie (az összes címet és listaelemet is beleértve). SOHA ne fordítsa le a tartalmat más nyelvre.
</language_enforcement>';
$string['promptplaceholder:quizz'] = 'Kötelező helyettesítők: <code>{$a->numquestions}</code> és <code>{$a->classcontent}</code>. Opcionális: <code>{$language}</code> (a tartalom felismert nyelvére cserélődik, pl. magyar).';
$string['promptplaceholder:single'] = 'Kötelező helyettesítő: <code>{$a}</code> (a lecke/fórum tartalmára cserélődik). Opcionális: <code>{$language}</code> (a tartalom felismert nyelvére cserélődik, pl. magyar).';
$string['promptsheading'] = 'MI-promptok';
$string['promptsheading_desc'] = 'Az MI-szolgáltatónak elküldött promptok. Az alapértelmezett értékek a nyelvi fájlból származnak; itt szerkeszthetők.';
$string['quizz:correct'] = 'Helyes válasz';
$string['quizz:question'] = 'Kérdés ';
$string['quizz:sendresponses'] = 'Válaszok elküldése';
$string['quizz:showresponse'] = 'A helyes válasz: ';
$string['quizz:wrong'] = 'Helytelen válasz';
$string['resourcenotfound'] = 'A megadott erőforrás nem található.';
$string['resourcenotprocessable'] = 'A megadott erőforrás tartalma nem dolgozható fel.';
$string['setting:backgroundmode'] = 'Generálás a háttérben';
$string['setting:backgroundmode_desc'] = 'Ha engedélyezve van, a kattintás csak a már elkészült tartalmat jeleníti meg; egyébként az erőforrás sorba kerül, és az „előkészítés alatt” üzenet látható. Engedélyezze az MI-gyorsítótárat is.';
$string['setting:batchsize'] = 'Erőforrások futásonként';
$string['setting:batchsize_desc'] = 'A feladat egy futása során generált erőforrások legnagyobb száma (minden erőforráshoz több MI-hívás szükséges).';
$string['setting:bgheading'] = 'Ütemezett generálás';
$string['setting:bgheading_desc'] = 'Ahelyett, hogy az MI-t egy hivatkozásra kattintáskor hívnánk meg, a tartalmat ütemezett feladatok állítják elő a háttérben, kis kötegekben. Az MI-gyorsítótár szükséges hozzá.';
$string['setting:contextlength'] = 'Kontextushossz';
$string['setting:contextlength_desc'] = 'Az MI-nek elküldött erőforrásszöveg legnagyobb tokenszáma.';
$string['setting:maxattempts'] = 'Kísérletek erőforrásonként';
$string['setting:maxattempts_desc'] = 'Ennyi sikertelen kísérlet után az erőforrás félre kerül, és csak egy nap elteltével, vagy ha valaki rákattint, próbálkozunk vele újra.';
$string['setting:maxruntime'] = 'Időkeret futásonként (másodperc)';
$string['setting:maxruntime_desc'] = 'Ennyi idő elteltével egy futás során már nem indul új erőforrás.';
$string['setting:prompt_detailedsummary'] = 'Prompt: részletes összefoglaló';
$string['setting:prompt_mindmap'] = 'Prompt: gondolattérkép';
$string['setting:prompt_quizz'] = 'Prompt: kvíz';
$string['setting:prompt_simplesummary'] = 'Prompt: egyszerű összefoglaló';
$string['setting:prompt_studyscript'] = 'Prompt: tanulási útmutató';
$string['smartedu_m2:addinstance'] = 'Új SmartEdu blokk hozzáadása';
$string['smartedu_m2:myaddinstance'] = 'Új SmartEdu blokk hozzáadása a Saját Moodle oldalhoz';
$string['status:generated'] = 'A tartalom elkészült';
$string['status:notgenerated'] = 'A tartalom még nem készült el';
$string['status:queued'] = 'Előkészítés alatt – a következő ütemezett generálás után lesz elérhető';
$string['status:toolong'] = 'Az erőforrás túl hosszú a feldolgozáshoz';
$string['studentinvisible'] = ' - rejtett a hallgatók elől';
$string['studyscript:title'] = 'Tanulási útmutató';
$string['summarytype'] = 'Összefoglaló típusa';
$string['summarytype:detailed'] = 'Részletes';
$string['summarytype:none'] = 'Nincs';
$string['summarytype:simple'] = 'Egyszerű';
$string['task:processqueue'] = 'SmartEdu: a sorban álló erőforrások MI-tartalmának generálása';
$string['task:scancourses'] = 'SmartEdu: a tartalom nélküli erőforrások sorba állítása';
$string['termsofuse'] = 'A SmartEdu blokk használatával elfogadja annak <a href="https://github.com/dired-ufla/moodle-block_smartedu_m2/blob/main/terms-of-use.md" target="_blank">Felhasználási feltételeit</a>.';
