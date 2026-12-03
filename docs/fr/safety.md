[← README](../../README-FR.md)

# Fonctionnalités de sécurité

### Protection de production

Par défaut, l'exécution des migrations en production nécessite le flag `--force` :

```bash
# Ceci demandera une confirmation en production
php artisan data:migrate

# Ceci s'exécutera sans demander
php artisan data:migrate --force
```

### Confirmation du nombre de lignes

Lorsqu'une migration estime qu'elle affectera plus de lignes que `confirm_threshold`, vous serez invité à confirmer :

```
Nombre estimé de lignes à affecter : 150 000
Cela dépasse le seuil de confirmation de 10 000 lignes.
Voulez-vous continuer ? (oui/non) [non] :
```

Ignorez avec `--no-confirm` ou `--force` :

```bash
php artisan data:migrate --no-confirm
```

### Sauvegarde automatique

Activez la sauvegarde automatique de la base de données avant les migrations (nécessite [spatie/laravel-backup](https://github.com/spatie/laravel-backup)) :

```bash
composer require spatie/laravel-backup
```

```php
// config/data-migrations.php
'safety' => [
    'auto_backup' => true,
],
```

La sauvegarde est lancée avant chaque migration qui déclare `$affectedTables`. Elle couvre toutes les bases configurées dans spatie/laravel-backup, pas seulement ces tables. Si elle échoue ou si le package est absent, la migration n'est pas exécutée et est enregistrée comme `failed`.

### Protection du timeout

Empêchez les migrations incontrôlées avec des limites de timeout :

```php
// config/data-migrations.php
'timeout' => 300, // Limite globale de 5 minutes

// Ou par migration
protected ?int $timeout = 600; // 10 minutes pour cette migration
```

Les helpers `chunk()`, `chunkLazy()` et `chunkUpdate()` vérifient le temps écoulé avant chaque ligne ou chaque lot et lèvent une `TimeoutException`. Dans une transaction, les changements sont annulés et la migration est enregistrée comme `failed` : la prochaine exécution la relance. Sans transaction, les lignes déjà traitées restent modifiées : la migration reste `running` et n'est relancée qu'avec `--retry-interrupted`. Une requête SQL unique n'est pas interrompue : utilisez pour cela les limites de votre SGBD.

En dernier recours, `set_time_limit()` arrête le processus une minute après la limite. Sous Linux, PHP n'y compte pas le temps passé à attendre la base de données.

### Migrations interrompues

Une migration dont le processus a été tué, ou dont le timeout est survenu hors transaction, reste `running`. `data:migrate` échoue, sans rien exécuter, jusqu'à ce que vous passiez `--retry-interrupted`. Voir [Relancer les migrations interrompues](commands.md#relancer-les-migrations-interrompues).

### Verrou de concurrence

Deux processus `data:migrate` lancés en même temps tenteraient tous deux d'insérer le même enregistrement de suivi. Passez `--isolated` à `data:migrate`, `data:rollback` ou `data:fresh` pour prendre d'abord un verrou de cache, exactement comme `php artisan migrate --isolated` :

```bash
# Ignore l'exécution (code de sortie 0) quand une autre commande de migration de données détient le verrou
php artisan data:migrate --isolated

# Idem, mais avec le code de sortie 12 au lieu de 0 quand le verrou est détenu
php artisan data:migrate --isolated=12
```

Les trois commandes partagent un seul verrou nommé `data-migrations` : `data:rollback --isolated` attend donc aussi la fin d'un `data:migrate --isolated` en cours. `data:fresh --isolated` conserve le verrou pendant qu'il exécute `data:migrate` en interne. Le verrou vit dans le store de cache indiqué par `lock.store` (le store par défaut si `null`) et expire après `lock.ttl` secondes si le processus est tué. Mettez `lock.enabled` à `true` pour prendre le verrou sans passer l'option :

```php
// config/data-migrations.php
'lock' => [
    'enabled' => true,
    'store' => 'redis',
    'ttl' => 7200,
],
