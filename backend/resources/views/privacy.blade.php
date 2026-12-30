@extends('layouts.app')
@section('title', 'Confidentialité — GALSEN 25')
@section('page', 'privacy')
@section('content')
<div class="rules" style="max-width:720px">
<h1>Confidentialité</h1>


<h2>Ce que nous enregistrons</h2>
<ul>
<li>Votre pseudo, votre adresse e-mail et un mot de passe protégé (jamais stocké en clair). Avec Google, nous recevons votre nom et votre adresse e-mail vérifiée.</li>
<li>Vos parties : coups, résultats, classements, tournois, amis et messages de chat.</li>
<li>Des informations techniques de sécurité : adresse IP lors des connexions sensibles et des actions d’administration.</li>
<li>Pour les notifications : un identifiant d’appareil ou de navigateur, uniquement si vous les activez.</li>
</ul>

<h2>Services utilisés</h2>
<ul>
<li><strong>Clerk et Google</strong> : connexion avec Google.</li>
<li><strong>Brevo</strong> : envoi des e-mails de sécurité (code de connexion, vérification d’adresse, mot de passe oublié). Aucun e-mail de notification ni de publicité.</li>
<li><strong>Firebase (Google) et Apple</strong> : acheminement des notifications push vers les applications.</li>
</ul>

<h2>Vos choix</h2>
<ul>
<li>Les notifications se règlent par catégorie dans votre profil et dans les réglages du téléphone.</li>
<li><strong>Supprimer votre compte</strong> : Profil, puis « Supprimer mon compte ». Votre pseudo, e-mail, amis, notifications et classements sont effacés ; vos parties passées restent visibles sous « Joueur supprimé ».</li>
</ul>

<h2>Contact</h2>
<p>{{ config('galsen.contact_email') }}</p>
</div>
@endsection
