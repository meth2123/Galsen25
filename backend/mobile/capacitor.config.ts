import type { CapacitorConfig } from '@capacitor/cli';

// Adresse du site : HTTPS en production. Pour tester sur le réseau local :
//   GALSEN_URL=http://192.168.1.20:8080 npx cap sync
const url = process.env.GALSEN_URL || 'https://galsen.example';

const config = {
  appId: 'sn.galsen25.app', // à remplacer par votre identifiant (nom de domaine à l'envers) AVANT de créer l'application dans Firebase
  appName: 'GALSEN 25',
  webDir: 'www',
  server: {
    url,
    cleartext: url.startsWith('http://'),
    errorPath: 'offline.html',
  },
  plugins: {
    FirebaseMessaging: { presentationOptions: ['alert', 'badge', 'sound'] },
  },
} as CapacitorConfig;

export default config;
