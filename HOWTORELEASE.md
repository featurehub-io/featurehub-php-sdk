# How to release

PHP packages are published on [Packagist](https://packagist.org), where Composer looks for them. Nothing is uploaded
to it. Packagist reads this repository, and every git tag that looks like a version becomes a version of
`featurehub/php-sdk`.

Publishing a GitHub release creates that tag, and runs the [release workflow](.github/workflows/release.yml), which:

1. checks that the tag is a version, such as `v1.2.3`
2. runs the build and the tests on every supported PHP version
3. tells Packagist to read the tag
4. waits until Composer can install the new version

## Setting it up

This is done once, before the first release.

### 1. Register the package

1. Create an account at [packagist.org](https://packagist.org/register/), or log in. The account owns the package, so
   use one that will still be there if somebody leaves.
2. Open [Submit](https://packagist.org/packages/submit), enter `https://github.com/featurehub-io/featurehub-php-sdk`
   and submit it. Packagist takes the name from `composer.json` on the default branch.
3. On the package's page, add at least one other maintainer.

The name cannot be changed later. Once the package exists, only its maintainers can publish other packages whose name
starts with `featurehub/`.

Until there is a release, Packagist only has the development version `dev-main`.

### 2. Give GitHub the token

1. Copy the **safe** API token from your [Packagist profile](https://packagist.org/profile/). It is enough to ask for
   an update. The main token can also change and delete packages, so do not use that one.
2. In this repository's **Settings → Environments**, create an environment named `packagist`. Add reviewers to it if
   somebody should approve each release.
3. Add two secrets to the environment:

| Secret               | Value                        |
|----------------------|------------------------------|
| `PACKAGIST_USERNAME` | the Packagist account's name |
| `PACKAGIST_TOKEN`    | its safe API token           |

### 3. Leave Packagist's own GitHub hook off

Packagist can also be told of every push by a hook in GitHub, which it sets up itself if you log in to it with GitHub
and allow it access to the `featurehub-io` organization. Packagist then publishes a tag as soon as it exists, without
waiting for the tests.

So do not give it access to the organization. If there is already a hook for `packagist.org` in **Settings →
Webhooks**, remove it. Packagist shows a warning that the package is not updated automatically, which is expected.

Without the hook, Packagist still looks at the repository about once a week, so `dev-main` can be a few days old. It
would also find a tag whose release failed: see below.

## Releasing a version

1. Check that everything to be released is merged into `main`, and that its checks and the end-to-end tests passed.
2. Choose the version by [Semantic Versioning](https://semver.org): a new major version if applications have to change
   something, a minor one for new features and a patch for fixes.
3. In GitHub, open **Releases → Draft a new release**. Create a tag such as `v1.2.3` on `main`, describe the changes and
   publish it. For a pre-release use `v1.2.3-alpha1`, `v1.2.3-beta1` or `v1.2.3-RC1`, and tick **Set as a pre-release**.
4. Watch **Publish to Packagist** in the Actions tab. When it is done, the version is on
   [the package's page](https://packagist.org/packages/featurehub/php-sdk).

Do not put a `version` in `composer.json`: Packagist takes it from the tag.

## If it fails

- **The tag is not a version, or the tests failed:** delete the release and its tag, so that Packagist does not find the
  tag later. Fix the problem in `main`, and release again.
- **Packagist refused the request:** check the two secrets, then run the failed job again.
- **Packagist does not have the version:** the package's page there says why it could not be read. Run the failed job
  again once that is fixed.

A version that is on Packagist cannot be changed, and its number cannot be used again even if it is deleted. If there is
something wrong with it, release a new one.
