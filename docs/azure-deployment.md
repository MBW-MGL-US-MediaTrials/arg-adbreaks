# Deploying to Azure

The app runs as one container on Azure App Service (Linux). The container runs nginx, PHP-FPM, the queue worker and the scheduler under supervisord (see [docker/](../docker)). Images are built and deployed by [deploy.yml](../.github/workflows/deploy.yml) on every push to `main`.

## Constraints

- **Run a single instance.** The database is SQLite on an Azure Files share. Azure Files is a network file system, so set `DB_JOURNAL_MODE=DELETE` (SQLite WAL is unreliable on it). Do not scale out. For more traffic or more instances, move to Azure Database for PostgreSQL or MySQL.
- `/` shows a short public landing page outside `APP_ENV=local` (the local study portal is hidden). Participants enter at `/experience`, staff use `/dev` (HTTP Basic auth in production).
- Cutting the root domain over replaces the existing site. Do that last (step 8), after the app works on its `azurewebsites.net` URL.

## 1. Variables

```bash
SUB=<subscription-id>
RG=rg-arg-adbreaks
LOC=eastus
SUFFIX=<short-unique-string>
ACR=acrargadbreaks$SUFFIX
PLAN=plan-arg-adbreaks
APP=app-arg-adbreaks-$SUFFIX
REDIS=redis-arg-adbreaks-$SUFFIX
SA=starg$SUFFIX
KV=kv-arg-adbreaks-$SUFFIX
DOMAIN=agileresearchgroup.com
az login && az account set --subscription $SUB
```

## 2. Resources

```bash
az group create -n $RG -l $LOC
az acr create -g $RG -n $ACR --sku Basic
az appservice plan create -g $RG -n $PLAN --is-linux --sku B1
az webapp create -g $RG -p $PLAN -n $APP --container-image-name $ACR.azurecr.io/adbreaks:latest
az redis create -g $RG -n $REDIS -l $LOC --sku Basic --vm-size c0
az storage account create -g $RG -n $SA -l $LOC --sku Standard_LRS
az storage share-rm create --storage-account $SA --name appdata
az keyvault create -g $RG -n $KV -l $LOC
```

## 3. Let the app pull images and read secrets

```bash
az webapp identity assign -g $RG -n $APP
PID=$(az webapp identity show -g $RG -n $APP --query principalId -o tsv)
az role assignment create --assignee $PID --role AcrPull --scope $(az acr show -n $ACR --query id -o tsv)
az keyvault set-policy -n $KV --object-id $PID --secret-permissions get list
az webapp config set -g $RG -n $APP --generic-configurations '{"acrUseManagedIdentityCreds": true}'
az webapp config container set -g $RG -n $APP --container-image-name $ACR.azurecr.io/adbreaks:latest --container-registry-url https://$ACR.azurecr.io
```

## 4. Persistent storage for the database

```bash
az webapp config storage-account add -g $RG -n $APP --custom-id appdata --storage-type AzureFiles \
  --account-name $SA --share-name appdata --access-key $(az storage account keys list -g $RG -n $SA --query '[0].value' -o tsv) \
  --mount-path /data
```

## 5. Secrets and settings

Put each secret in Key Vault, then reference it from App Settings.

```bash
az keyvault secret set --vault-name $KV -n app-key --value "$(php artisan key:generate --show)"
az keyvault secret set --vault-name $KV -n vimeo-token --value '<new Vimeo token>'
az keyvault secret set --vault-name $KV -n admin-password --value '<strong password>'
az keyvault secret set --vault-name $KV -n nuevo-license --value '<Nuevo license for the new domain>'
az keyvault secret set --vault-name $KV -n redis-password --value "$(az redis list-keys -g $RG -n $REDIS --query primaryKey -o tsv)"

kv() { echo "@Microsoft.KeyVault(VaultName=$KV;SecretName=$1)"; }

az webapp config appsettings set -g $RG -n $APP --settings \
  WEBSITES_PORT=8080 WEBSITES_ENABLE_APP_SERVICE_STORAGE=false \
  APP_NAME="ARG Ad Breaks" APP_ENV=production APP_DEBUG=false APP_URL=https://$DOMAIN APP_RELEASE=v1.0 \
  APP_KEY="$(kv app-key)" TRUSTED_PROXIES='*' \
  DB_CONNECTION=sqlite DB_DATABASE=/data/database.sqlite DB_JOURNAL_MODE=DELETE \
  SESSION_DRIVER=redis CACHE_STORE=redis REDIS_CLIENT=phpredis \
  REDIS_HOST=tls://$REDIS.redis.cache.windows.net REDIS_PORT=6380 REDIS_PASSWORD="$(kv redis-password)" \
  VIMEO_ACCESS_TOKEN="$(kv vimeo-token)" \
  VIMEO_CONTENT_FOLDER_URI=/users/16432050/projects/31263172 \
  VIMEO_CREATIVE_FOLDER_URI=/users/16432050/projects/31263228 \
  NUEVO_LICENSE_KEY="$(kv nuevo-license)" \
  DEV_ADMIN_USERNAME=admin DEV_ADMIN_EMAIL=<staff email> DEV_ADMIN_PASSWORD="$(kv admin-password)" \
  RUN_SEED=true
```

`RUN_SEED=true` loads the demo data on the first start only. Remove it afterwards:

```bash
az webapp config appsettings delete -g $RG -n $APP --setting-names RUN_SEED
```

## 6. GitHub Actions login (OIDC, no stored passwords)

```bash
APPID=$(az ad app create --display-name gh-arg-adbreaks --query appId -o tsv)
az ad sp create --id $APPID
az ad app federated-credential create --id $APPID --parameters '{"name":"main","issuer":"https://token.actions.githubusercontent.com","subject":"repo:<org>/<repo>:ref:refs/heads/main","audiences":["api://AzureADTokenExchange"]}'
SCOPE=$(az group show -n $RG --query id -o tsv)
az role assignment create --assignee $APPID --role Contributor --scope $SCOPE
az role assignment create --assignee $APPID --role AcrPush --scope $(az acr show -n $ACR --query id -o tsv)
```

In the GitHub repo set the secrets `AZURE_CLIENT_ID` (`$APPID`), `AZURE_TENANT_ID`, `AZURE_SUBSCRIPTION_ID`, and the variables `AZURE_ACR_NAME` (`$ACR`) and `AZURE_WEBAPP_NAME` (`$APP`). Push to `main` (or run the workflow manually) to deploy.

## 7. Verify on the Azure URL

```bash
curl https://$APP.azurewebsites.net/version
curl -I https://$APP.azurewebsites.net/dev        # expect 401 (Basic auth)
az webapp log tail -g $RG -n $APP
```

Then sign in to `/dev`, sync the catalog, create ad breaks, reload, and play the video through `/experience`.

## 8. Cut over the root domain

Do this only after step 7 passes and the owner of the existing site has agreed.

```bash
az webapp show -g $RG -n $APP --query inboundIpAddress -o tsv     # A record value
az webapp show -g $RG -n $APP --query customDomainVerificationId -o tsv   # TXT value
```

At the DNS provider for agileresearchgroup.com:
- Replace the apex `A` record with the IP above.
- Add a `TXT` record named `asuid` with the verification ID.

Then:

```bash
az webapp config hostname add -g $RG --webapp-name $APP --hostname $DOMAIN
az webapp config ssl create -g $RG -n $APP --hostname $DOMAIN
az webapp config ssl bind -g $RG -n $APP --certificate-thumbprint <thumbprint from previous command> --ssl-type SNI
az webapp update -g $RG -n $APP --https-only true
```

To roll back, restore the previous DNS records.
