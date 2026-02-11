# PostgreSQL Schema Streaming

Application PHP pour streamer des schémas PostgreSQL depuis une sauvegarde vers une nouvelle base de données.

## 🎯 À quoi ça sert ?

Restaurer rapidement et efficacement **2 schémas PostgreSQL** à partir d'une sauvegarde complète, sans saturer les ressources.

## ⚡ Caractéristiques

- ✅ Streaming par batch (75k lignes par requête)
- ✅ Traitement parallèle (2 workers)
- ✅ Monitoring en temps réel
- ✅ Stable et fiable

## 🚀 Déploiement rapide

### 1. Variables d'environnement

Attention, les bases de données PG ne doivent pas être link à l'application

```bash
clever env set CC_PHP_VERSION "8.2"
clever env set CC_WEBROOT "/public"
clever env set CC_POST_BUILD_HOOK "./run_restore.sh"

clever env set SOURCE_POSTGRESQL_ADDON_HOST "source-host"
clever env set SOURCE_POSTGRESQL_ADDON_PORT "source-port"
clever env set SOURCE_POSTGRESQL_ADDON_DB "source_db"
clever env set SOURCE_POSTGRESQL_ADDON_USER "user"
clever env set SOURCE_POSTGRESQL_ADDON_PASSWORD "password"

clever env set DEST_POSTGRESQL_ADDON_HOST "dest-host"
clever env set DEST_POSTGRESQL_ADDON_PORT "dest-port"
clever env set DEST_POSTGRESQL_ADDON_DB "dest_db"
clever env set DEST_POSTGRESQL_ADDON_USER "user"
clever env set DEST_POSTGRESQL_ADDON_PASSWORD "password"
```

### 2. Suivre la progression

Via SSH

```bash
clever ssh
tail -f /tmp/restore.log
```

## 🔧 Configuration

### Changer les schémas

Éditer `scripts/restore.php` :

```php
$tables = array('table1', 'table2');
```

Ajuster le batch

```php
$batch_size = 75000;  // Augmenter pour plus rapide, diminuer pour plus stable
```

Nombre de workers (selon le nombre de vcpu des DB)

```php
$num_workers = 2;
```

