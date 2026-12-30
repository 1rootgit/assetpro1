# Demandes d’intervention et bons de travail

## Activation

1. Sauvegarder la base AssetPro.
2. Dans phpMyAdmin, sélectionner la base AssetPro et importer `database/user_roles_migration.sql`.
3. Importer `database/maintenance_workflow.sql`.
4. Importer `database/dimo_maint_migration.sql`.
5. Importer `database/equipment_family_migration.sql` pour créer le catalogue des familles et affecter les équipements existants à « À classer ».
6. Ouvrir AssetPro et utiliser les liens « Mes demandes d’intervention » ou « Gestion des DI » et « Bons de travail ».

Le script ajoute trois tables sans modifier les tables existantes. Il peut être réimporté si les tables ont déjà été créées.

## Fonctionnement

- Un chef de service soumet une demande pour un équipement de son service.
- Le Chef de service Maintenance refuse avec un motif ou approuve, affecte un compte Maintenance et planifie le BT.
- Le Chef de service Maintenance peut modifier la planification avant le démarrage.
- Le Chef de service Maintenance démarre et termine les travaux. La clôture demande un compte rendu et accepte un coût en DA.
- Le démarrage et la clôture alimentent l’historique de maintenance existant.
- Chaque DI conserve son historique d’étapes. Chaque BT accepte plusieurs activités horodatées liées aux organes et aux symptômes.
- Chaque équipement appartient à une famille. Les familles se gèrent dans Paramètres; les organes restent définis sur chaque équipement.
- Les PDF DI et BT sont accessibles depuis le détail de la demande.
- Les notifications apparaissent dans la cloche et dans les rappels. Les statistiques du tableau de bord utilisent les demandes et BT enregistrés.

Les comptes actifs « Chef de service Maintenance » servent à l’affectation des BT. Créez au moins un compte de ce rôle dans Utilisateurs pour accepter et traiter des demandes.

## Rôles utilisateur

Importez aussi `database/user_roles_migration.sql` pour convertir les anciens rôles :

- `admin` devient `admin_it`
- `manager` devient `chef_service`
- Les comptes sans ancien rôle sont affectés selon leur service. Sans service, ils deviennent `admin_it`. Avec un service, ils deviennent `chef_service`.

Après migration, l’Administrateur IT gère les comptes et les paramètres. Le Chef de service Maintenance gère les DI et BT pour tous les services. Le Chef de service ne voit que les équipements et demandes de son service.

## Vérification locale

Exécuter `php tests/workflow_pdf_test.php` pour vérifier la génération PDF. Après import SQL, tester une demande avec un compte chef de service, puis l’approbation et la clôture avec les comptes concernés.
