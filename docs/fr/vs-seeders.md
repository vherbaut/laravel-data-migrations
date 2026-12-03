[← README](../../README-FR.md)

# Migrations de données vs Seeders

Une question fréquente : *"Pourquoi ne pas simplement utiliser les Seeders Laravel ?"*

Les Seeders et les Migrations de données servent des **objectifs fondamentalement différents** :

| Aspect | Seeders | Migrations de données |
|--------|---------|----------------------|
| **Objectif** | Peupler des données de dev/test | Transformer des données de production |
| **Environnement** | Développement, test | Production, staging |
| **Suivi** | Aucun, peut s'exécuter plusieurs fois | Versionné, s'exécute une fois par environnement |
| **Rollback** | Non supporté | Support complet du rollback |
| **Historique** | Aucun enregistrement d'exécution | Piste d'audit complète (quand, lignes affectées, durée) |
| **Sync équipe** | Coordination manuelle | Automatique, comme les migrations de schéma |
| **Progression** | Aucun retour | Barres de progression, comptage des lignes |
| **Sécurité** | Aucune protection | Dry-run, confirmations, sauvegardes* |

_*La fonctionnalité de sauvegarde nécessite [spatie/laravel-backup](https://github.com/spatie/laravel-backup)_

### Quand utiliser les Seeders

```php
// Seeders : Peupler des données de test pour le développement
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->count(100)->create();  // Crée des utilisateurs fictifs
    }
}
```

Utilisez les seeders quand vous devez :
- Générer des données fictives pour le développement local
- Réinitialiser votre base de données à un état connu
- Créer des fixtures de test

### Quand utiliser les Migrations de données

```php
// Migrations de données : Transformer des vraies données de production
return new class extends DataMigration
{
    protected string $description = 'Migrer les valeurs de statut legacy vers le nouvel enum';

    public function up(): void
    {
        // Transforme les données de production existantes
        $affected = DB::table('orders')
            ->where('status', 'pending_payment')
            ->update(['status' => 'awaiting_payment']);

        $this->affected($affected);
    }

    public function down(): void
    {
        DB::table('orders')
            ->where('status', 'awaiting_payment')
            ->update(['status' => 'pending_payment']);
    }
};
```

Utilisez les migrations de données quand vous devez :
- Transformer des données de production existantes
- Remplir de nouvelles colonnes avec des valeurs calculées
- Normaliser ou nettoyer des données legacy
- Migrer des données entre des changements de schéma
- Garantir que tous les membres de l'équipe/environnements appliquent les mêmes changements

### Le problème avec l'utilisation des Seeders pour les transformations de données

```php
// NE FAITES PAS ÇA : utiliser des seeders pour des changements de données en production
class FixUserEmailsSeeder extends Seeder
{
    public function run(): void
    {
        // Problèmes :
        // 1. Pas de suivi : peut s'exécuter deux fois et corrompre les données
        // 2. Pas de rollback si quelque chose se passe mal
        // 3. Pas de piste d'audit : quand a-t-il été exécuté ?
        // 4. Les membres de l'équipe ne savent pas s'ils doivent l'exécuter
        // 5. Pas de retour de progression sur les grands ensembles de données
        DB::table('users')->update([
            'email' => DB::raw('LOWER(email)')
        ]);
    }
}
```

**Les Migrations de données résolvent tous ces problèmes** en traitant les changements de données avec la même rigueur que les changements de schéma.
