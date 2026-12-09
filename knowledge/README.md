# Knowledge base

Help pages for the helpdesk bot. Each `*.md` file (except this README) is one article: the first `# ` heading is the title, the rest is the content. Load or refresh them with:

```powershell
docker compose exec backend php artisan kb:sync
```

Only public help content belongs here – never personal or customer data (S-12).
