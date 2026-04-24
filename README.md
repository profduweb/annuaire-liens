# Annuaire de liens

Plugin WordPress pour créer et gérer un annuaire de liens organisé par catégories.

## Fonctionnalités

- Type de contenu WordPress natif pour les liens.
- Bloc Gutenberg avec pagination et styles d'affichage.
- Shortcodes pour affichage simple ou groupé.
- Import/export CSV.
- Catégories hiérarchiques.
- Validation des fichiers CSV et des URL.

## Sécurité

La version publique `5.0.1` inclut plusieurs durcissements:

- Import par lots avec jetons temporaires côté serveur plutôt que chemins de fichiers exposés au navigateur.
- Fichiers CSV temporaires stockés dans un dossier temporaire contrôlé par le plugin.
- Export CSV protégé contre l'injection de formules tableur.
- AJAX du bloc limité aux utilisateurs authentifiés pouvant modifier des articles.
- Logs d'import protégés contre l'accès web direct lorsque le serveur le supporte, avec IP anonymisées.

## Installation

1. Téléversez le dossier du plugin dans `wp-content/plugins/annuaire-liens`.
2. Activez le plugin dans l'administration WordPress.
3. Ajoutez vos liens depuis le menu **Annuaire**.

## Licence

GPLv2 or later.
