# Profil et réglages

Le bouton 👤 dans l'en-tête du menu ouvre votre **profil** avec tous les réglages personnels. « ← Retour » ou la touche retour de l'appareil le ferme.

![Profil](img/profil.jpg)

## Compte {#konto}

Nom, nom d'utilisateur et vos groupes d'intervention. Ici, vous changez votre **photo de profil** et votre **mot de passe** et vous vous **déconnectez**. Les règles qu'un mot de passe doit respecter (par défaut : au moins 10 caractères, ni votre nom d'utilisateur ni un mot de passe courant) sont fixées par votre organisation ; la boîte de dialogue les affiche ; si l'actuel ne remplit pas ces conditions, l'app en demande un nouveau à la connexion. La déconnexion efface l'état enregistré sur l'appareil. Sous **Apps connectées**, vous voyez les appareils sur lesquels l'app native est connectée avec votre compte et pouvez les déconnecter. Lorsque vous changez votre mot de passe, tous les autres navigateurs et apps sont déconnectés tant que la case **Déconnecter les autres appareils et apps** est cochée. Après cinq mots de passe erronés, la connexion est bloquée pendant 15 minutes. Une connexion inutilisée pendant 90 jours (app : 180 jours, sauf avec push) expire.

### Authentification à deux facteurs {#zwei-faktor}

Avec l'**authentification à deux facteurs** (2FA), la connexion demande, en plus du mot de passe, un code à 6 chiffres d'une application d'authentification sur ton téléphone (par exemple Google Authenticator, Microsoft Authenticator, 2FAS, Aegis ou 1Password). Quelqu'un qui connaît ton mot de passe ne peut ainsi pas entrer dans ton compte.

1. Touche **Configurer la 2FA** et saisis ton mot de passe.
2. Scanne le code QR avec l'application d'authentification. Sur le téléphone lui-même, **Ouvrir dans l'application** ouvre directement l'application ; sinon saisis la **clé** à la main.
3. Saisis le code affiché par l'application et touche **Activer**.
4. Conserve les **codes de récupération** en lieu sûr (imprimés ou dans un gestionnaire de mots de passe). Ils ne sont affichés que maintenant. Chacun vaut une fois et remplace le code si tu n'as pas ton téléphone sous la main.

Ensuite, chaque connexion (navigateur et application) demande le code. Un code faux compte comme un mot de passe faux. **Nouveaux codes de récupération** en crée de nouveaux (les anciens deviennent invalides), **Désactiver la 2FA** revient au mot de passe seul ; les deux demandent le mot de passe et un code. Dans l'administration, tu trouves la même chose dans le menu du compte sous **Authentification à deux facteurs**.

> ! Téléphone perdu et plus de codes de récupération ? L'administration peut désactiver ton authentification à deux facteurs.

## Alarme {#alarmierung}

- **Disponibilité** : si vous êtes actuellement alarmé (voir ci-dessous).
- **Mode exercice** : pour les types d'intervention qui le prévoient (p. ex. exercices), vous êtes alarmé comme pour une alarme critique.
- Activer ou désactiver les **notifications push** et envoyer un essai.
- **Installer l'app**, si le navigateur le propose.
- **Alarme de test** : choisir le niveau (Critique, Élevé, Normal, Silencieux) et toucher « Alarme de test dans 30 s ». Après 30 secondes, une alarme de ce niveau arrive seulement chez vous, sans intervention. Entre-temps, fermez l'app ou verrouillez l'écran pour voir si le son, « Ne pas déranger » et le push fonctionnent comme souhaité. « Annuler » arrête le test avant.

> Sans push sur l'appareil, l'alarme de test n'arrive que tant que l'app est ouverte. C'est exactement ce que montre le test.

L'administration peut en plus déclencher régulièrement une **alarme d'exercice** pour tous ; elle apparaît comme une alarme de test avec le titre « Alarme d'exercice ». Si tes apps sont joignables, tu le vois dans « Mes interventions ».

## Absence {#abwesenheit}

Avec **+ Saisir une absence**, vous vous désinscrivez pour une période (vacances, maladie) ou suspendez votre disponibilité. « Jusqu'au » vide signifie jusqu'à nouvel avis. Pendant une absence :

- vous n'êtes pas alarmé (pas de push),
- vous voyez quand même les interventions et pouvez participer volontairement,
- le menu affiche l'avis ⏸.

Vous terminez les absences en cours avec **Terminer**, les absences planifiées, vous les retirez. L'administration peut aussi saisir des absences pour vous.

## Horaires de disponibilité réguliers {#einsatzzeiten}

Sous **Alarme → Horaires de disponibilité réguliers**, vous définissez par jour de la semaine et heure quand vous voulez être alarmé. **+ Saisir une règle** propose deux types :

- **Suspendu régulièrement** : pendant ces heures, vous n'êtes pas alarmé, p. ex. lu–ve 07:00–17:00 pendant le travail.
- **Horaire de disponibilité** : dès que vous avez au moins un horaire de disponibilité, vous n'êtes plus alarmé que pendant ces horaires, p. ex. piquet sa, di 00:00–00:00 (même heure = journée entière).

Si « Jusqu'à » est avant « De », la règle passe minuit ; les heures après minuit comptent pour le jour choisi (ve 20:00–02:00 = vendredi soir jusqu'au samedi 02:00). Les règles agissent comme une absence : pas d'alarme de mobilisation, les interventions en cours restent visibles et vous pouvez rejoindre volontairement. En haut, à la disponibilité, vous voyez si vous êtes actuellement « suspendu régulièrement » ou « hors horaire de disponibilité » et à partir de quand vous serez de nouveau alarmé. Au maximum 20 règles par personne ; l'administration peut aussi les saisir pour vous.

## Calendrier {#kalender}

Le calendrier (carte **Calendrier** dans le menu sans intervention, au-dessus du plan d'exercices, dans le profil près des horaires de disponibilité ou dans l'en-tête de l'administration) montre tout ce qui a une date au même endroit :

- vos absences et horaires de disponibilité réguliers,
- les interventions auxquelles vous avez participé (avec le droit « Statistique », toutes),
- les exercices et interventions planifiés du plan d'exercices ; si l'inscription est ouverte, vous vous y inscrivez ou désinscrivez directement (**Je participe**, **Je ne participe pas**, **Retirer**). Les responsables d'exercice voient toutes les planifications avec date et les ouvrent dans l'administration avec **Ouvrir**,
- les formations qui expirent.

En haut, vous changez de mois (‹ Aujourd'hui ›), basculez entre **Mois** et **Liste** et affichez ou masquez des catégories. Toucher un jour affiche ses entrées. Avec le droit « Gérer les absences », vous choisissez « Toutes les personnes » et voyez les absences et horaires de tous. L'appareil mémorise votre choix.

## Affichage {#anzeige}

- **Langue** : allemand, anglais, français ou italien. « Automatique » prend la langue de l'appareil, sinon la valeur par défaut de l'organisation. Le choix vaut pour votre compte (aussi dans l'administration et pour les notifications push) ; la page se recharge ensuite. Dans l'administration, vous la choisissez dans le menu du compte en haut à droite, à la connexion sous le bouton « Se connecter ».
- **Thème de couleurs** : « Automatique (comme l'appareil) » (par défaut), « Sombre » ou « Clair ». Le choix vaut uniquement pour cet appareil et ce navigateur et agit immédiatement sur toutes les pages de l'app (app d'intervention, administration, aide). Le bouton ☀️/🌙 (p. ex. dans l'en-tête de cette page) bascule directement entre clair et sombre ; on ne revient à « Automatique » que par cette sélection. Les symboles de la carte et leurs légendes restent sombres pour rester lisibles sur la vue aérienne.
- **Mode nuit** : en plus de « Sombre » et « Clair », il y a « Nuit (rouge) » et « Rouge automatiquement la nuit (dès le coucher du soleil) ». En mode nuit, tout, y compris la carte, les symboles et les photos, apparaît uniquement en nuances de rouge pour préserver la vision nocturne. La variante automatique suit l'appareil le jour et passe au rouge après le coucher du soleil sur le lieu de l'intervention (sans intervention : à ta position). Dans l'app, le choix se trouve sous « Mode nuit (rouge) » (Désactivé / Toujours / Automatique la nuit).
- **Mode gants** : boutons, lignes de liste, boutons de la carte et touche d'émission plus grands pour l'utilisation avec des gants. Tu peux l'activer et le désactiver directement avec le bouton 🧤 de la fenêtre « Affichage ». Pour utiliser la radio sans maintenir la touche, active aussi « Appuyer sur la touche d'émission au lieu de la maintenir ».
- **Garder l'écran allumé pendant une intervention** : l'écran ne s'éteint pas tant qu'une intervention est affichée. Dans le navigateur, seulement s'il prend en charge la fonction (sinon une remarque s'affiche). Ces réglages valent uniquement pour cet appareil.
- **Système de coordonnées** : LV95 (par défaut), LV03, WGS84 décimal ou en degrés/minutes/secondes, ou masquer les coordonnées.
- **Vitesses** : en m/s, en km/h ou les deux (p. ex. « 1.8 m/s (6.5 km/h) »), pour la vitesse du courant, la distance fluviale et les hélicoptères. Avec km/h, tu saisis aussi la vitesse du courant en km/h. « Par défaut » reprend le réglage de l'organisation.
- **App de navigation** pour le bouton 🧭 : Google Maps, Plans d'Apple, Waze ou une autre app.

## Temps dans l'eau {#wasserzeit}

Si la fonction « Temps dans l'eau » est activée, choisis ici ta **protection thermique** habituelle (aucune, combinaison néoprène, combinaison étanche). Elle est présélectionnée dans chaque intervention ; pendant l'intervention, tu peux la modifier, la direction d'intervention aussi. « Valeur par défaut de l'organisation » reprend le réglage de l'administration. L'administration peut aussi la régler dans le dialogue « Modifier l'utilisateur ».

## Stations de mesure {#messstationen}

Dans la carte **Niveau & débit**, vous composez vos propres stations de mesure (jusqu'à 20). Recherche par cours d'eau ou lieu, ↑ déplace, ✕ retire. Elles apparaissent dans la fenêtre [Stations de mesure](#einsatz/messstationen), aussi sans intervention.

## Radio {#funk}

- **Écoute** : lire immédiatement les nouvelles annonces tant que l'app est ouverte.
- Utilisation du bouton de parole : maintenir, ou toucher pour démarrer et arrêter.

## Assistant IA {#ai}

Pour chaque fonction de l'assistant IA, vous choisissez dans quelle mesure il vous aide : désactivé, **sur demande** (bouton ✨) ou **en accompagnement** (la proposition est prête à l'ouverture). Plus que ce que l'administration permet n'est pas possible.

## Véhicules {#fahrzeuge}

Si les véhicules sont aussi suivis hors des interventions, vous donnez ici votre accord pour que l'app native annonce les balises à proximité. **Scanner les véhicules maintenant** cherche immédiatement les véhicules à proximité et les annonce (voir [Véhicules et balises](#app/beacons)). Avec le droit nécessaire, vous enregistrez ici une nouvelle balise.

## Documents {#dokumente}

La carte **Documents** indique combien d'entrées sont enregistrées hors ligne sur l'appareil et combien de confirmations de lecture sont ouvertes. **Enregistrer hors ligne maintenant** met à jour immédiatement la copie hors ligne, **Mes propositions** montre vos propositions à la rédaction avec leur état. Vous pouvez retirer les propositions ouvertes. Plus sous [Documents](#einsatz/dokumente).

## Formation {#ausbildung}

La carte **Formation** montre vos formations et compétences avec leur validité : valide, expire bientôt, expirée ou manquante (obligatoire). Si c'est permis, vous saisissez vous-même une formation achevée. Ce qui est en suspens est aussi signalé par un avis dans le menu.

## Version {#version}

La carte **Version** montre la version de l'app et du serveur. **Nouveautés** liste les changements des dernières versions. Après une mise à jour, cette liste apparaît une fois d'elle-même.

## Mentions légales {#rechtliches}

Liens vers le mode d'emploi, les mentions légales, les licences et la déclaration de protection des données de l'organisation.
