[← README](../../README-FR.md)

# Écrire des migrations de données

### Propriétés des migrations

| Propriété | Type | Défaut | Description |
|-----------|------|--------|-------------|
| `$description` | `string` | `''` | Description lisible de ce que fait cette migration |
| `$affectedTables` | `array` | `[]` | Liste des tables modifiées par cette migration (documentation/sauvegarde) |
| `$withinTransaction` | `bool` | `true` | Encapsuler la migration dans une transaction |
| `$chunkSize` | `int` | `1000` | Taille de lot par défaut pour les opérations par lots |
| `$chunkColumn` | `string` | `'id'` | Colonne clé utilisée par `chunk()`, `chunkLazy()` et `chunkUpdate()` pour paginer |
| `$idempotent` | `bool` | `false` | Cette migration peut-elle être exécutée plusieurs fois sans danger |
| `$connection` | `?string` | `null` | Connexion de base de données à utiliser (null = défaut) |
| `$timeout` | `?int` | `0` | Temps d'exécution maximum en secondes (0 = config, null = illimité) |

### Migration basique

```php
return new class extends DataMigration
{
    protected string $description = 'Désactiver les utilisateurs inactifs depuis un an';

    protected array $affectedTables = ['users'];

    public function up(): void
    {
        $affected = DB::table('users')
            ->where('status', 'active')
            ->where('last_login_at', '<', now()->subYear())
            ->update(['status' => 'inactive']);

        $this->affected($affected);
    }
};
```

### Migration par lots (grands ensembles de données)

Pour les grands ensembles de données, utilisez le traitement par lots pour éviter les problèmes de mémoire et les transactions longues :

```php
return new class extends DataMigration
{
    protected string $description = 'Recalculer les totaux des commandes';

    protected array $affectedTables = ['orders'];

    protected int $chunkSize = 500;

    protected bool $withinTransaction = false; // Important pour les grands ensembles

    public function up(): void
    {
        $total = $this->getEstimatedRows();
        $this->startProgress($total, "Traitement de {$total} commandes...");

        $this->chunk('orders', function ($order) {
            $newTotal = DB::table('order_items')
                ->where('order_id', $order->id)
                ->sum('price');

            DB::table('orders')
                ->where('id', $order->id)
                ->update(['total' => $newTotal]);

            $this->affected();
        });

        $this->finishProgress();
    }

    public function getEstimatedRows(): ?int
    {
        return DB::table('orders')->count();
    }
};
```

### Migration idempotente

Migrations sûres à exécuter plusieurs fois :

```php
return new class extends DataMigration
{
    protected string $description = 'Normaliser les adresses email en minuscules';

    protected bool $idempotent = true;

    public function up(): void
    {
        // Ne traite que les enregistrements non normalisés
        DB::table('users')
            ->whereRaw('email != LOWER(email)')
            ->cursor()
            ->each(function ($user) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['email' => strtolower($user->email)]);

                $this->affected();
            });
    }
};
```

### Migration réversible

Implémentez `down()` pour permettre le rollback :

```php
return new class extends DataMigration
{
    protected string $description = 'Marquer les anciennes commandes comme archivées';

    protected array $affectedTables = ['orders'];

    public function up(): void
    {
        $affected = DB::table('orders')
            ->where('status', 'shipped')
            ->where('shipped_at', '<', '2025-01-01')
            ->update(['status' => 'archived']);

        $this->affected($affected);
    }

    public function down(): void
    {
        // Uniquement les lignes que up() a pu toucher
        DB::table('orders')
            ->where('status', 'archived')
            ->where('shipped_at', '<', '2025-01-01')
            ->update(['status' => 'shipped']);
    }
};
```

`down()` s'exécute sur les données du jour, pas sur celles de l'époque. N'écrivez un `down()` que si vous pouvez identifier les lignes modifiées par `up()` et retrouver leur valeur exacte. Un calcul arrondi (`price * 1.1` puis `price / 1.1`) ou un `truncate()` ne sont pas des retours arrière.

> **Note :** Les migrations générées ne déclarent pas `down()`. Une migration sans `down()` est ignorée par `data:rollback`. N'ajoutez pas de `down()` vide : la migration serait marquée comme annulée sans qu'aucune donnée ne soit restaurée.

### Utiliser une connexion de base de données spécifique

```php
return new class extends DataMigration
{
    protected ?string $connection = 'tenant';

    public function up(): void
    {
        $this->db()->table('settings')->update(['migrated' => true]);
    }
};
```

### Définir un timeout d'exécution

```php
return new class extends DataMigration
{
    protected ?int $timeout = 3600; // Maximum 1 heure

    public function up(): void
    {
        $this->chunk('orders', fn ($order) => $this->process($order));
    }
};
```

La limite est vérifiée par `chunk()`, `chunkLazy()` et `chunkUpdate()` avant chaque unité de travail. Voir [Timeout](safety.md#protection-du-timeout).

## Méthodes disponibles

### Accès à la base de données

```php
// Obtenir la connexion de base de données configurée
$this->db()->table('users')->get();
```

### Suivi de progression

```php
// Démarrer une barre de progression
$this->startProgress(1000, 'Traitement des enregistrements...');

// Incrémenter de 1
$this->incrementProgress();

// Incrémenter de N
$this->addProgress(10);

// Définir la progression absolue
$this->setProgress(500);

// Terminer et effacer la barre de progression
$this->finishProgress();

// Obtenir le pourcentage actuel
$percentage = $this->getProgressPercentage();
```

### Traitement par lots

```php
// Traiter les enregistrements un par un, paginés par clé (chunkById en interne)
$processed = $this->chunk('table_name', function ($record) {
    // Traiter chaque enregistrement
    // La progression est automatiquement incrémentée
});

// Itération lazy économe en mémoire (lazyById en interne)
$processed = $this->chunkLazy('table_name', function ($record) {
    // Traiter chaque enregistrement
});

// Mise à jour massive par lots (pour les requêtes UPDATE)
$affected = $this->chunkUpdate(
    'table_name',
    ['status' => 'processed'],
    function ($query) {
        $query->where('status', 'pending');
    }
);

// Taille de lot et colonne clé optionnelles (défauts : $chunkSize et $chunkColumn)
$processed = $this->chunk('legacy_table', fn ($record) => $this->process($record), 500, 'legacy_id');
```

Les trois helpers parcourent la table par clé : la colonne clé doit être unique et le callback ne doit pas la modifier. `chunkUpdate()` sélectionne les clés des prochaines lignes correspondantes puis met à jour cette plage de clés : chaque ligne est visitée une fois et la boucle se termine même si la mise à jour laisse les lignes dans le prédicat. Enveloppez les conditions `OR` dans une closure à l'intérieur du callback, comme avec `chunkById()`.

Les lignes mises à jour par `chunkUpdate()` sont enregistrées comme lignes affectées tant que la migration n'appelle jamais `affected()`. Dès qu'elle l'appelle, seul son propre comptage est retenu.

### Comptage des lignes

```php
// Incrémenter les lignes affectées de 1
$this->affected();

// Incrémenter d'un montant spécifique
$this->affected(100);

// Obtenir le total des lignes affectées (utilisé dans les logs)
$count = $this->getRowsAffected();
```

### Sortie console

```php
// Message d'information (console uniquement)
$this->info('Traitement terminé !');

// Message d'avertissement
$this->warn('Certains enregistrements ont été ignorés.');

// Message d'erreur
$this->error('Échec du traitement de l\'enregistrement.');

// Message de log (vers le canal de log configuré + console)
$this->log('Migration terminée avec succès.');
$this->log('Une erreur s\'est produite.', 'error');
```

### Informations de simulation

Surchargez `dryRun()` pour fournir des informations détaillées pendant `--dry-run` :

```php
public function dryRun(): array
{
    return [
        'description' => $this->getDescription(),
        'affected_tables' => $this->affectedTables,
        'estimated_rows' => $this->getEstimatedRows(),
        'reversible' => $this->isReversible(),
        'idempotent' => $this->idempotent,
        'uses_transaction' => $this->withinTransaction,
    ];
}
```

## Bonnes pratiques

### Recommandations générales

1. **Toujours tester en staging d'abord**. Exécutez la migration sur une copie des données. `--dry-run` liste ce qui va s'exécuter, pas les changements
2. **Gardez les migrations focalisées**. Un changement logique par migration
3. **Documentez avec `$description`**. Votre futur vous vous remerciera
4. **Définissez `$affectedTables`**. Permet la sauvegarde automatique et la documentation

### Pour les grands ensembles de données

1. **Désactivez les transactions**. Définissez `$withinTransaction = false` pour éviter les timeouts de verrou
2. **Utilisez les lots**. Traitez les enregistrements par lots pour éviter l'épuisement de la mémoire
3. **Implémentez `getEstimatedRows()`**. Permet le suivi de progression et les demandes de confirmation
4. **Utilisez `chunkLazy()`**. Plus économe en mémoire que `chunk()` pour les très grands ensembles

### Pour la sécurité

1. **Rendez les migrations idempotentes**. Sûres à ré-exécuter si interrompues
2. **Implémentez `down()` quand possible**. Permet le rollback
3. **Utilisez le comptage de lignes**. Appelez `$this->affected()` pour un logging précis
4. **Activez la sauvegarde automatique**. Pour les transformations de données critiques

### Pour le débogage

1. **Utilisez `$this->log()`**. Log vers le fichier et la console
2. **Exécutez avec le flag `-v`**. Voir les traces d'erreur
3. **Vérifiez `data:status`**. Voir l'historique des migrations et les échecs
