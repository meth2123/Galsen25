# GALSEN 25 : applications Android et iOS (Capacitor)

L'application charge le site (GALSEN_URL) dans une coque native. Elle ajoute les notifications natives
(Firebase) et le retour par lien profond (galsen25://) après une connexion Google faite dans le navigateur du téléphone.

## 1. Firebase (une fois)
1. console.firebase.google.com : créer un projet.
2. Ajouter une application Android avec l'identifiant de capacitor.config.ts (appId) -> télécharger google-services.json
   -> le placer dans mobile/ (jamais dans git).
3. Ajouter une application iOS avec le même identifiant -> télécharger GoogleService-Info.plist.
4. iOS : Paramètres du projet > Cloud Messaging > téléverser la clé APNs (.p8) créée dans le compte Apple Developer.
5. Paramètres > Comptes de service > Générer une nouvelle clé privée -> placer le fichier sur le SERVEUR dans
   storage/app/firebase-service-account.json (dossier privé, jamais dans git), puis dans .env : FCM_PROJECT_ID=<id du projet>
6. Test serveur : php artisan galsen:push-test votre@email.sn

## 2. Android
A. Sur un ordinateur avec Android Studio : GALSEN_URL=https://votre-site bash scripts/setup-android.sh
   puis npx cap open android (Run pour tester, Build > Generate Signed Bundle pour le Play Store).
B. Sans ordinateur : créer un dépôt GitHub contenant seulement ce dossier mobile/, ajouter les secrets
   GALSEN_URL et GOOGLE_SERVICES_JSON_BASE64 (base64 -w0 google-services.json), lancer l'action « Android (APK de test) »
   et télécharger l'APK dans les artefacts. Un APK de test ne peut pas être publié sur le Play Store (il faut un bundle signé).

## 3. iOS (macOS obligatoire)
1. npm install (mêmes paquets que scripts/setup-android.sh), puis npx cap add ios, npx cap sync ios.
2. Xcode : ajouter GoogleService-Info.plist à la cible App ; capacités « Push Notifications » et « Background Modes > Remote notifications ».
3. Info > URL Types : identifiant = appId, schéma = galsen25 (lien profond de la connexion Google).
4. Suivre la section iOS du README de @capacitor-firebase/messaging (ajouts dans AppDelegate.swift pour que le jeton Firebase soit renvoyé).
5. Signature (compte Apple Developer), puis TestFlight.

## 4. Avant les stores
- Comptes développeur : Google Play (paiement unique), Apple Developer Program (abonnement annuel) : vérifiez les tarifs actuels.
- Page de confidentialité : https://votre-site/confidentialite (à compléter et faire relire).
- Suppression de compte dans l'application : Profil > Supprimer mon compte (exigée par les deux stores).
- Clerk et Brevo en mode production avec votre vrai domaine ; HTTPS et wss (Reverb) derrière un proxy.
- Apple peut refuser une simple coque de site web (règle sur les fonctions minimales) : les notifications natives et le lien profond sont vos arguments ; préparez des captures et une description des fonctions propres à l'application.

## 5. À vérifier sur un vrai téléphone
- window.Capacitor.isNativePlatform() est vrai dans la page chargée (débogage distant Chrome : chrome://inspect).
- Le jeton Firebase est enregistré (table push_subscriptions, channel = fcm) et galsen:push-test fait vibrer le téléphone.
- Toucher la notification ouvre la bonne page.
- « Continuer avec Google » ouvre le navigateur, puis ramène dans l'application connecté.
