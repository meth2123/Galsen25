@extends('layouts.app')
@section('title', 'Règles — GALSEN 25')
@section('page', 'rules')
@section('content')
<div class="rules" style="max-width:720px">
<h1>Les règles</h1>
<p class="lead">Une variante sénégalaise des dames sur 5 × 5. Le serveur applique chacune de ces règles.</p>

<p><a class="btn" href="/apprendre">Apprendre en jouant (5 exercices)</a></p>

<h2>Le plateau</h2>
<p>25 cases, 12 pions noirs et 12 pions blancs, une seule case vide au départ. Les noirs commencent.</p>

<h2>Déplacer un pion</h2>
<p>Un pion avance d’une case tout droit, ou se déplace d’une case à gauche ou à droite. Il ne recule jamais et ne va jamais en diagonale.</p>

<h2>Capturer</h2>
<p>Un pion saute par-dessus un pion adverse voisin (devant, à gauche ou à droite) et atterrit sur la case libre juste derrière. Un saut retire un seul pion. La capture en arrière est interdite.</p>

<h2>Prises successives</h2>
<p>Après une prise, le même pion doit continuer s’il peut encore capturer. Si plusieurs prises sont possibles, vous choisissez votre chemin. Le pion ne peut jamais repartir dans la direction opposée à sa dernière prise, y compris celui qui vient de devenir roi : il peut en revanche continuer dans les autres directions. Vous pouvez vous arrêter, mais l’adversaire peut alors réclamer le surplace sur ce pion.</p>

<h2>Le surplace</h2>
<ul>
<li>La capture n’est pas obligatoire.</li>
<li>Si vous aviez une ou plusieurs captures et que vous jouez autre chose sans capturer, l’adversaire peut retirer l’un des pions qui pouvaient capturer. Il doit le réclamer tout de suite.</li>
<li>Si vous capturez avec l’un de vos pions, plus aucun surplace ne s’applique aux autres.</li>
</ul>

<h2>Le roi</h2>
<p>Un pion qui atteint la dernière rangée adverse devient roi immédiatement, même au milieu d’une prise. Le roi se déplace en ligne droite, horizontalement ou verticalement, sur plusieurs cases libres. Il capture dans les quatre directions et atterrit sur n’importe quelle case libre derrière le pion capturé.</p>

<h2>Le dernier pion</h2>
<p>Un joueur qui n’a plus qu’un pion le voit devenir roi aussitôt.</p>

<h2>Fin de partie</h2>
<ul>
<li>Plus aucun pion : défaite, même pour un roi.</li>
<li>Un pion chacun : match nul, sauf si le joueur qui doit jouer peut capturer : il joue alors sa prise (ou l’adversaire réclame le surplace).</li>
<li>Temps à zéro : défaite immédiate.</li>
<li>Abandon : victoire de l’adversaire.</li>
<li>Déconnexion prolongée (au-delà du délai de reconnexion) : victoire de l’adversaire, en partie entre joueurs.</li>
</ul>

<h2>Tournois</h2>
<p>Tout joueur inscrit peut créer un tournoi (élimination directe ou système suisse, en 5 ou 10 minutes) et inviter qui il veut, par pseudo, lien ou code. Les parties de tournoi sont amicales et ne modifient jamais le classement. En élimination directe, un nul est rejoué avec les couleurs inversées (3 parties au plus, puis le mieux classé passe). En système suisse, victoire = 1 point, nul = 0,5 point, départage par Buchholz.</p>

<h2>Revoir une partie</h2>
<p>Toute partie terminée peut être revue coup par coup, avec le graphique de l’avantage matériel. Les parties en cours restent privées.</p>

<h2>Parties classées</h2>
<p>Elles se jouent en 5 ou 10 minutes et alimentent le classement correspondant. Les parties amicales, y compris contre l’IA, ne le modifient jamais.</p>
</div>
@endsection
