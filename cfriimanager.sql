-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Généré le : lun. 14 déc. 2026
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `cfriimanager`
--

-- --------------------------------------------------------

-- --------------------------------------------------------

--
-- Structure de la table `filieres`
--

CREATE TABLE `filieres` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(255) NOT NULL,
  `montant` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `inscrits`
--

CREATE TABLE `inscrits` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(255) NOT NULL,
  `prenom` varchar(255) NOT NULL,
  `date_naissance` date NOT NULL,
  `filiere` varchar(255) NOT NULL,
  `montant_paye` int(11) NOT NULL,
  `matricule` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `telephone` varchar(40) DEFAULT NULL,
  `promotion_id` bigint(20) UNSIGNED DEFAULT NULL,
  `classe` varchar(255) DEFAULT NULL,
  `statut` varchar(255) NOT NULL DEFAULT 'actif',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- --------------------------------------------------------

--
-- Structure de la table `paiements`
--

CREATE TABLE `paiements` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `inscrit_id` bigint(20) UNSIGNED NOT NULL,
  `paye` int(11) NOT NULL,
  `montant_total` int(11) NOT NULL,
  `reste` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

-- --------------------------------------------------------

--
-- Structure de la table `presences`
--

CREATE TABLE `presences` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `inscrit_id` bigint(20) UNSIGNED NOT NULL,
  `examen_id` bigint(20) UNSIGNED DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `date` date NOT NULL,
  `heure` time NOT NULL,
  `statut` enum('present','absent') NOT NULL DEFAULT 'absent',
  `incident` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `promotions`
--

CREATE TABLE `promotions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(255) NOT NULL,
  `annee_academique` varchar(20) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `matieres`
--

CREATE TABLE `matieres` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `filiere_id` bigint(20) UNSIGNED NOT NULL,
  `nom` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `filiere_user`
--

CREATE TABLE `filiere_user` (
  `filiere_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `matiere_user`
--

CREATE TABLE `matiere_user` (
  `matiere_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `examens`
--

CREATE TABLE `examens` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `filiere_id` bigint(20) UNSIGNED NOT NULL,
  `promotion_id` bigint(20) UNSIGNED DEFAULT NULL,
  `matiere_id` bigint(20) UNSIGNED DEFAULT NULL,
  `formateur_id` bigint(20) UNSIGNED NOT NULL,
  `titre` varchar(255) NOT NULL,
  `instructions` text DEFAULT NULL,
  `ouvre_a` datetime NOT NULL,
  `ferme_a` datetime NOT NULL,
  `duree_minutes` smallint(5) UNSIGNED NOT NULL,
  `note_maximale` decimal(8,2) NOT NULL DEFAULT 20.00,
  `coefficient` decimal(6,2) NOT NULL DEFAULT 1.00,
  `note_reussite` decimal(8,2) DEFAULT NULL,
  `type` varchar(255) NOT NULL DEFAULT 'theorique',
  `statut` varchar(255) NOT NULL DEFAULT 'brouillon',
  `cible` varchar(255) NOT NULL DEFAULT 'promotion',
  `classe` varchar(255) DEFAULT NULL,
  `tentatives_max` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `melanger_questions` tinyint(1) NOT NULL DEFAULT 0,
  `melanger_choix` tinyint(1) NOT NULL DEFAULT 0,
  `retour_questions` tinyint(1) NOT NULL DEFAULT 1,
  `afficher_note` tinyint(1) NOT NULL DEFAULT 0,
  `afficher_correction` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `examen_inscrit`
--

CREATE TABLE `examen_inscrit` (
  `examen_id` bigint(20) UNSIGNED NOT NULL,
  `inscrit_id` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `questions`
--

CREATE TABLE `questions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `examen_id` bigint(20) UNSIGNED NOT NULL,
  `type` varchar(255) NOT NULL,
  `enonce` text NOT NULL,
  `consigne` text DEFAULT NULL,
  `points` decimal(8,2) NOT NULL,
  `options` json DEFAULT NULL,
  `reponse_attendue` json DEFAULT NULL,
  `fichier` varchar(255) DEFAULT NULL,
  `ordre` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `compositions`
--

CREATE TABLE `compositions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `examen_id` bigint(20) UNSIGNED NOT NULL,
  `inscrit_id` bigint(20) UNSIGNED NOT NULL,
  `statut` varchar(255) NOT NULL DEFAULT 'en_cours',
  `consignes_acceptees` tinyint(1) NOT NULL DEFAULT 0,
  `commencee_a` datetime NOT NULL,
  `soumise_a` datetime DEFAULT NULL,
  `question_order` json DEFAULT NULL,
  `note_automatique` decimal(8,2) NOT NULL DEFAULT 0.00,
  `note_finale` decimal(8,2) DEFAULT NULL,
  `commentaire_correction` text DEFAULT NULL,
  `corrigee_par` bigint(20) UNSIGNED DEFAULT NULL,
  `corrigee_a` datetime DEFAULT NULL,
  `publiee_a` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `reponses`
--

CREATE TABLE `reponses` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `composition_id` bigint(20) UNSIGNED NOT NULL,
  `question_id` bigint(20) UNSIGNED NOT NULL,
  `contenu` json DEFAULT NULL,
  `fichier` varchar(255) DEFAULT NULL,
  `note` decimal(8,2) DEFAULT NULL,
  `commentaire` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'admin',
  `inscrit_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `created_at`, `updated_at`) VALUES
(1, 'PDG', 'cfriimanager@gmail.com', '$2y$10$4lzdHGS0ovBJJUYdXkRZm.KQRaEej/qTMGrrRN1xpARgJczOLUKOG', NULL, NULL);

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `filieres`
--
ALTER TABLE `filieres`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `inscrits`
--
ALTER TABLE `inscrits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `inscrits_matricule_unique` (`matricule`),
  ADD UNIQUE KEY `inscrits_email_unique` (`email`),
  ADD KEY `inscrits_promotion_id_foreign` (`promotion_id`);

--
-- Index pour la table `paiements`
--
ALTER TABLE `paiements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `paiements_inscrit_id_foreign` (`inscrit_id`);

--
-- Index pour la table `presences`
--
ALTER TABLE `presences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `presences_inscrit_id_foreign` (`inscrit_id`),
  ADD KEY `presences_examen_id_foreign` (`examen_id`),
  ADD KEY `presences_user_id_foreign` (`user_id`),
  ADD UNIQUE KEY `presences_examen_id_inscrit_id_unique` (`examen_id`,`inscrit_id`);

--
-- Index pour les nouvelles tables académiques et les examens
--

ALTER TABLE `promotions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `promotions_nom_annee_academique_unique` (`nom`,`annee_academique`);

ALTER TABLE `matieres`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `matieres_filiere_id_nom_unique` (`filiere_id`,`nom`);

ALTER TABLE `filiere_user`
  ADD PRIMARY KEY (`filiere_id`,`user_id`),
  ADD KEY `filiere_user_user_id_foreign` (`user_id`);

ALTER TABLE `matiere_user`
  ADD PRIMARY KEY (`matiere_id`,`user_id`),
  ADD KEY `matiere_user_user_id_foreign` (`user_id`);

ALTER TABLE `examens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `examens_filiere_id_foreign` (`filiere_id`),
  ADD KEY `examens_promotion_id_foreign` (`promotion_id`),
  ADD KEY `examens_matiere_id_foreign` (`matiere_id`),
  ADD KEY `examens_formateur_id_foreign` (`formateur_id`);

ALTER TABLE `examen_inscrit`
  ADD PRIMARY KEY (`examen_id`,`inscrit_id`),
  ADD KEY `examen_inscrit_inscrit_id_foreign` (`inscrit_id`);

ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `questions_examen_id_foreign` (`examen_id`);

ALTER TABLE `compositions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `compositions_inscrit_id_foreign` (`inscrit_id`),
  ADD KEY `compositions_corrigee_par_foreign` (`corrigee_par`),
  ADD KEY `compositions_examen_id_inscrit_id_statut_index` (`examen_id`,`inscrit_id`,`statut`);

ALTER TABLE `reponses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reponses_composition_id_question_id_unique` (`composition_id`,`question_id`),
  ADD KEY `reponses_question_id_foreign` (`question_id`);

--
-- Index pour la table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`),
  ADD UNIQUE KEY `users_inscrit_id_unique` (`inscrit_id`);

--
-- AUTO_INCREMENT pour les tables
--

--
-- AUTO_INCREMENT pour la table `filieres`
--
ALTER TABLE `filieres`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `inscrits`
--
ALTER TABLE `inscrits`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT pour la table `paiements`
--
ALTER TABLE `paiements`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `presences`
--
ALTER TABLE `presences`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

ALTER TABLE `promotions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `matieres`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `examens`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `questions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `compositions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `reponses`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `paiements`
--
ALTER TABLE `paiements`
  ADD CONSTRAINT `paiements_inscrit_id_foreign` FOREIGN KEY (`inscrit_id`) REFERENCES `inscrits` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `presences`
--
ALTER TABLE `presences`
  ADD CONSTRAINT `presences_inscrit_id_foreign` FOREIGN KEY (`inscrit_id`) REFERENCES `inscrits` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `presences_examen_id_foreign` FOREIGN KEY (`examen_id`) REFERENCES `examens` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `presences_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `users`
  ADD CONSTRAINT `users_inscrit_id_foreign` FOREIGN KEY (`inscrit_id`) REFERENCES `inscrits` (`id`) ON DELETE SET NULL;

ALTER TABLE `inscrits`
  ADD CONSTRAINT `inscrits_promotion_id_foreign` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON DELETE SET NULL;

ALTER TABLE `matieres`
  ADD CONSTRAINT `matieres_filiere_id_foreign` FOREIGN KEY (`filiere_id`) REFERENCES `filieres` (`id`) ON DELETE CASCADE;

ALTER TABLE `filiere_user`
  ADD CONSTRAINT `filiere_user_filiere_id_foreign` FOREIGN KEY (`filiere_id`) REFERENCES `filieres` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `filiere_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `matiere_user`
  ADD CONSTRAINT `matiere_user_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `matiere_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `examens`
  ADD CONSTRAINT `examens_filiere_id_foreign` FOREIGN KEY (`filiere_id`) REFERENCES `filieres` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `examens_promotion_id_foreign` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `examens_matiere_id_foreign` FOREIGN KEY (`matiere_id`) REFERENCES `matieres` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `examens_formateur_id_foreign` FOREIGN KEY (`formateur_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

ALTER TABLE `examen_inscrit`
  ADD CONSTRAINT `examen_inscrit_examen_id_foreign` FOREIGN KEY (`examen_id`) REFERENCES `examens` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `examen_inscrit_inscrit_id_foreign` FOREIGN KEY (`inscrit_id`) REFERENCES `inscrits` (`id`) ON DELETE CASCADE;

ALTER TABLE `questions`
  ADD CONSTRAINT `questions_examen_id_foreign` FOREIGN KEY (`examen_id`) REFERENCES `examens` (`id`) ON DELETE CASCADE;

ALTER TABLE `compositions`
  ADD CONSTRAINT `compositions_examen_id_foreign` FOREIGN KEY (`examen_id`) REFERENCES `examens` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `compositions_inscrit_id_foreign` FOREIGN KEY (`inscrit_id`) REFERENCES `inscrits` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `compositions_corrigee_par_foreign` FOREIGN KEY (`corrigee_par`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `reponses`
  ADD CONSTRAINT `reponses_composition_id_foreign` FOREIGN KEY (`composition_id`) REFERENCES `compositions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reponses_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
