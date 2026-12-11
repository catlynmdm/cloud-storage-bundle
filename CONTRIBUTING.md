# Contributing

Thanks for helping. Bug reports and pull requests are welcome at
https://github.com/catlynmdm/cloud-storage-bundle.

## Before you open a pull request

- One change per pull request, with a short description of what and why.
- Add or update a test when you change behaviour.
- Never commit real credentials, keys or bucket names from a live project. Tests use in-memory storages.
- New fonts or icons go in `public/vendor/` with their license, and get a line in `THIRD-PARTY-NOTICES.md`.
- Contributions are accepted under the GNU General Public License version 3.

## Run the checks locally

The unit tests need no database or cloud account.

```bash
docker run --rm -it -v "$PWD":/app -w /app catlynmdm/php:8.5 composer install
docker run --rm -it -v "$PWD":/app -w /app catlynmdm/php:8.5 vendor/bin/phpunit
```

CI runs the same steps on every pull request.
