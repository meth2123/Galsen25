// Ajoute le lien profond galsen25:// à l'application Android (retour de la connexion Google).
import fs from 'node:fs';

const file = 'android/app/src/main/AndroidManifest.xml';
let xml = fs.readFileSync(file, 'utf8');

if (xml.includes('android:scheme="galsen25"')) {
  console.log('Lien profond déjà présent.');
} else {
  const filter = `
            <intent-filter>
                <action android:name="android.intent.action.VIEW" />
                <category android:name="android.intent.category.DEFAULT" />
                <category android:name="android.intent.category.BROWSABLE" />
                <data android:scheme="galsen25" />
            </intent-filter>`;
  xml = xml.replace('</intent-filter>', '</intent-filter>' + filter); // après le premier filtre (lancement)
  fs.writeFileSync(file, xml);
  console.log('Lien profond galsen25:// ajouté.');
}
