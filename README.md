# Plateforme scolaire CFRII

Application de gestion scolaire en **PHP natif**, avec PDO, MySQL/MariaDB et un point d’entrée `index.php` à la racine. Elle ne s’appuie pas sur Laravel et ne lit aucun fichier `.env`. Les bibliothèques Composer conservées servent uniquement à produire des PDF et à écrire les montants en lettres.

## Fonctionnalités

### Comptes et accès

- Connexion, déconnexion et modification du profil.
- Rôles `admin`, `formateur`, `etudiant` et `surveillant`.
- Inscription étudiante avec accès bloqué jusqu’à l’activation du dossier.
- Protection des pages par rôle, jeton CSRF sur les formulaires et mots de passe hachés.

### Gestion académique et administrative

- Création et mise à jour des filières, frais, promotions et matières.
- Création des comptes formateurs et surveillants et affectation des formateurs.
- Dossiers étudiants : matricule, filière, promotion, classe, statut et compte de connexion.
- Recherche et import CSV UTF-8 séparé par virgules ou points-virgules.
- Enregistrement des paiements, calcul du solde, reçu PDF et bilan filtrable.
- Présences générales ou par examen, avec statut et rapport d’incident.

### Examens et résultats

- Création et modification des brouillons, programmation, publication et ciblage par promotion, classe ou étudiants sélectionnés.
- Questions à choix unique/multiple, vrai/faux, réponse courte, développement, pratique, dépôt de fichier, association et classement.
- Documents joints privés, sauvegarde automatique des réponses, chronomètre et soumission automatique à l’expiration.
- Correction automatique des types pris en charge et correction manuelle des copies nécessitant une évaluation.
- Publication des résultats, relevé PDF, export CSV/PDF et statistiques de réussite par filière.

Les étudiants ne voient que les examens qui leur sont attribués. Les documents joints et remises sont conservés sous `storage/private` et distribués après contrôle des droits.

## Installation locale (MySQL/MariaDB)

Prérequis : PHP 8.1 ou ultérieur avec `pdo_mysql`, `mbstring` et `fileinfo`, Composer, Apache avec `AllowOverride All`, et MySQL/MariaDB.

1. Crée la base `cfriimanager` et importe [`cfriimanager.sql`](./cfriimanager.sql) avec phpMyAdmin ou le client MySQL. Le dump contient le schéma complet et les données de départ conservées.
2. Copie `config/database.example.php` vers `config/database.php`, puis renseigne les paramètres MySQL. Ce fichier PHP local remplace `.env`; ne publie pas les identifiants de ta base.
3. À la racine du projet, installe les deux bibliothèques non-Laravel :

   ```bash
   composer install --no-dev
   ```

4. Configure Apache pour servir la racine du projet afin que son `index.php` soit le point d’entrée, et vérifie que `.htaccess` est autorisé. Accorde au processus PHP le droit d’écrire dans `storage/private`.
5. Ouvre le site dans le navigateur et connecte-toi avec le compte administrateur initial ci-dessous.

### Compte administrateur initial

- **Adresse courriel :** `cfriimanager@gmail.com`
- **Mot de passe :** temporaire, communiqué séparément afin de ne pas stocker un secret en clair dans le dépôt.

Change ce mot de passe immédiatement depuis **Mon profil** après la première connexion. Le dump contient uniquement son hash; réimporter le dump ne réinitialise pas le mot de passe d’une base déjà installée.

Si la base a déjà été importée et que tu veux appliquer ce mot de passe temporaire, exécute une fois :

```sql
UPDATE users
SET password = '$2y$10$xtebE1RM2VyZ.jrWcwiAp.ACtwUvs/Rn/qwO0uDnxvmsDaBlniiXq'
WHERE email = 'cfriimanager@gmail.com' AND role = 'admin';
```

Ne déploie pas le dépôt complet comme racine publique sans les règles d’accès fournies dans `.htaccess`. Pour la production, préfère configurer Apache avec une racine publique dédiée et protéger `config`, `src` et `storage`.

## Soumission automatique des examens expirés

La soumission est vérifiée à chaque requête et peut aussi être déclenchée de façon régulière par `cron.php`. En production, configure une tâche planifiée chaque minute.

Exemple Windows (Planificateur de tâches), avec `php.exe` et le chemin du projet adaptés à ton poste :

```text
Programme : C:\chemin\vers\php.exe
Arguments : D:\chemin\vers\cfriimanage\cron.php
Déclencheur : toutes les minutes
```

Exemple cron Linux :

```cron
* * * * * /usr/bin/php /chemin/vers/cfriimanage/cron.php
```

## Notes

- La base utilisée par l’application est MySQL/MariaDB; SQLite n’est pas utilisé.
- L’import étudiant accepte les fichiers CSV, pas les classeurs Excel.
- Les fichiers importés ou remis sont limités en taille et en formats autorisés.
- Aucun service de courriel n’est configuré : l’activation des inscriptions et la publication des notes se font depuis l’application.
