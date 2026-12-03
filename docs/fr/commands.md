[← README](../../README-FR.md)

# Commandes console

| Commande | Description |
|----------|-------------|
| `make:data-migration {name}` | Créer un nouveau fichier de migration de données |
| `data:migrate` | Exécuter toutes les migrations de données en attente |
| `data:rollback` | Annuler le dernier lot de migrations |
| `data:status` | Afficher le statut de toutes les migrations |
| `data:fresh` | Réinitialiser et ré-exécuter toutes les migrations |
| `data:prune` | Supprimer les enregistrements de suivi dont le fichier de migration n'existe plus |

### make:data-migration

Créer un nouveau fichier de migration de données.

```bash
php artisan make:data-migration {name} [options]
```

| Option | Description |
|--------|-------------|
| `--table=` | Spécifier la table concernée |
| `--chunked` | Utiliser le template de migration par lots |
| `--idempotent` | Marquer la migration comme idempotente |
| `--path=` | Répertoire de création du fichier, relatif au chemin de base sauf avec `--realpath` |
| `--realpath` | Considérer `--path` comme un chemin absolu |

**Exemples :**

```bash
# Migration basique
php artisan make:data-migration update_user_statuses

# Migration par lots pour grands ensembles de données
php artisan make:data-migration process_orders --table=orders --chunked

# Migration idempotente (sûre à ré-exécuter)
php artisan make:data-migration normalize_emails --idempotent
```

### data:migrate

Exécuter les migrations de données en attente.

```bash
php artisan data:migrate [options]
```

| Option | Description |
|--------|-------------|
| `--dry-run` | Lister les migrations en attente avec leurs métadonnées déclarées (description, tables, estimation, réversibilité), sans les exécuter |
| `--force` | Forcer l'exécution en environnement de production |
| `--step` | Attribuer un numéro de lot distinct à chaque migration afin de pouvoir les annuler une par une |
| `--no-confirm` | Ignorer les demandes de confirmation du nombre de lignes |
| `--retry-interrupted` | Relancer les migrations qu'un processus tué a laissées enregistrées comme `running` |
| `--isolated[=CODE]` | Ne rien exécuter si une autre commande de migration de données détient le verrou partagé, avec `CODE` comme code de sortie optionnel (voir [Verrou de concurrence](safety.md#verrou-de-concurrence)) |
| `--path=*` | N'utiliser que les migrations de données trouvées dans ces répertoires (répétable, relatif au chemin de base sauf avec `--realpath`) |
| `--realpath` | Considérer les valeurs de `--path` comme des chemins absolus |

#### Rejouer les migrations échouées ou annulées

Les migrations enregistrées comme `failed` ou `rolled_back` sont considérées comme en attente : le prochain `data:migrate` les ré-exécute et remplace l'enregistrement précédent. `data:rollback` ne cible que les migrations `completed` (ou encore `running`).

#### Relancer les migrations interrompues

Un processus tué en cours de migration (redémarrage, manque de mémoire, déploiement) laisse l'enregistrement à `running`. `data:migrate` ne peut pas savoir si un autre processus est encore à l'œuvre : il signale ces migrations et se termine avec le code 1 sans rien exécuter, car les suivantes peuvent en dépendre. Vérifiez que plus rien ne tourne et dans quel état sont les données, puis lancez :

```bash
php artisan data:migrate --retry-interrupted
```

La migration repart du début. Le travail déjà validé (hors transaction) n'est pas annulé, `up()` doit donc pouvoir être rejoué. Avec plusieurs serveurs, passez `--isolated` pour qu'un serveur n'échoue pas parce qu'un autre est encore en train de migrer.

### data:rollback

Annuler les migrations de données.

```bash
php artisan data:rollback [options]
```

| Option | Description |
|--------|-------------|
| `--step=N` | Annuler les N dernières migrations |
| `--batch=N` | Annuler un numéro de lot spécifique |
| `--force` | Forcer l'exécution en environnement de production |
| `--isolated[=CODE]` | Ne rien exécuter si une autre commande de migration de données détient le verrou partagé, avec `CODE` comme code de sortie optionnel (voir [Verrou de concurrence](safety.md#verrou-de-concurrence)) |
| `--path=*` | N'utiliser que les migrations de données trouvées dans ces répertoires (répétable, relatif au chemin de base sauf avec `--realpath`) |
| `--realpath` | Considérer les valeurs de `--path` comme des chemins absolus |

**Exemples :**

```bash
# Annuler le dernier lot
php artisan data:rollback

# Annuler les 3 dernières migrations
php artisan data:rollback --step=3

# Annuler le lot numéro 2
php artisan data:rollback --batch=2
```

### data:status

Afficher le statut de toutes les migrations de données.

```bash
php artisan data:status [options]
```

| Option | Description |
|--------|-------------|
| `--pending` | Afficher uniquement les migrations en attente |
| `--ran` | Afficher uniquement les migrations terminées |
| `--json` | Afficher la liste en tableau JSON (un objet par migration avec `name`, `status`, `batch`, `rows_affected`, `duration_ms`, `ran_at`, `orphaned`) |

Les enregistrements dont le fichier de migration a été supprimé sont listés aussi, marqués `(orphaned)` dans la table et comptés dans la ligne de résumé. Supprimez-les avec `data:prune`.

### data:fresh

Réinitialiser et ré-exécuter toutes les migrations de données.

```bash
php artisan data:fresh [options]
```

| Option | Description |
|--------|-------------|
| `--force` | Forcer l'exécution en environnement de production |
| `--isolated[=CODE]` | Ne rien exécuter si une autre commande de migration de données détient le verrou partagé, avec `CODE` comme code de sortie optionnel (voir [Verrou de concurrence](safety.md#verrou-de-concurrence)) |

> **Attention :** Cette commande supprimera tous les enregistrements de migration et ré-exécutera chaque migration. À utiliser avec précaution.

### data:prune

Supprimer les enregistrements de suivi dont le fichier de migration n'existe plus (ceux que `data:status` marque comme orphelins).

```bash
php artisan data:prune [options]
```

| Option | Description |
|--------|-------------|
| `--force` | Forcer l'exécution en environnement de production |

La commande refuse de s'exécuter quand le répertoire des migrations ne contient aucun fichier alors que des enregistrements existent, afin qu'un `path` mal configuré ne puisse pas vider la table.
