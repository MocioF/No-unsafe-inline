#!/usr/bin/env bash

if [ $# -lt 1 ]; then
  echo "Run utilities"
  echo "----------------------"
  echo "  usage: $0 <command> [options]"
  echo "    <command> can be any of: up, down, console, setup, wordpress, deps, phpunit, test, format, bundle, svnsync, svnpush"
  echo " .  [options]: --verbose"
  exit 1
fi

COMMAND=$1
VERBOSE=$2

PLUGIN_PATH="/var/www/html/wp-content/plugins/no-unsafe-inline"

compose_exec() {
  declare command=$1

  docker-compose exec -T wordpress /bin/bash -l -c "$command"
}

plugin_cmd() {
  declare command=$1

  echo "cd $PLUGIN_PATH && $command"
}

setup() {
  wordpress
  deps
  phpunit
}

up() {
  docker-compose up -d
}

down() {
  docker-compose down
}

console() {
  docker-compose exec wordpress /bin/bash
}

wordpress() {
  CMD='wp core install --url=https://localhost --title="No unsafe-inline" --admin_user=admin --admin_password=admin --admin_email=info@no-unsafe-inline.co --allow-root &&
       wp plugin update --all --allow-root'
  compose_exec "$CMD"
}

deps() {
  CMD=$(plugin_cmd 'rm -rf vendor && composer install')
  compose_exec "$CMD"
}

phpunit() {
  CMD=$(plugin_cmd './bin/install-wp-tests.sh $WORDPRESS_DB_NAME $WORDPRESS_DB_USER $WORDPRESS_DB_PASSWORD $WORDPRESS_DB_HOST latest true')
  compose_exec "$CMD"
}

test() {
  CMD=$(plugin_cmd 'vendor/bin/phpunit --debug')
  compose_exec "$CMD"
}

format() {
  CMD=$(plugin_cmd 'vendor/bin/phpcbf')
  compose_exec "$CMD"
}

DIST_PATH="dist"
SVN_PATH="$DIST_PATH/svn"
# Named as the plugin folder: the zip of the GitHub release contains this folder, so that
# WordPress installs it in wp-content/plugins/no-unsafe-inline.
PLUGIN_SLUG="no-unsafe-inline"
OUTPUT_PATH="$DIST_PATH/$PLUGIN_SLUG"

# Folders of the libraries not needed by the plugin (tests, documentation, benchmarks, the C
# extension of rubix/tensor), removed from vendor/ of the package (about 23 MB of 33 MB).
# Explicit paths: a folder named "test" or "docs" can be code in another library.
VENDOR_PRUNE=(
  amphp/parallel/docs
  amphp/sync/docs
  dekor/php-array-table/tests
  joomla/string/Tests
  psr/http-message/docs
  rubix/ml/benchmarks
  rubix/ml/docs
  rubix/ml/tests
  rubix/tensor/benchmarks
  rubix/tensor/docs
  rubix/tensor/ext
  rubix/tensor/tests
  wamania/php-stemmer/test
)

# Classes loaded to check vendor/ after the removal.
VENDOR_CHECK_CLASSES=(
  'IvoPetkov\HTML5DOMDocument'
  'Masterminds\HTML5'
  'League\Uri\Uri'
  'League\Uri\Components\Query'
  'Highlight\Highlighter'
  'Rubix\ML\Classifiers\KNearestNeighbors'
  'Rubix\ML\Clusterers\DBSCAN'
  'Rubix\ML\Persisters\Filesystem'
  'Tensor\Matrix'
  'dekor\ArrayToTextTable'
  'Beager\Nilsimsa'
)

create_dist() {
  rm -rf $DIST_PATH
  mkdir -p $SVN_PATH $OUTPUT_PATH
  cp -Rp admin includes languages mu-plugin public src composer.json composer.lock index.php LICENSE.txt no-unsafe-inline.php readme.txt uninstall.php $OUTPUT_PATH
  (cd $OUTPUT_PATH && composer install --quiet --no-dev --no-autoloader)
  for dir in "${VENDOR_PRUNE[@]}"; do
    rm -rf "$OUTPUT_PATH/vendor/$dir"
  done
  find "$OUTPUT_PATH/vendor" -type d -name .github -prune -exec rm -rf {} +
  # The autoloader is built after the removal, so that its class map has no removed files.
  (cd $OUTPUT_PATH && composer dump-autoload --quiet --no-dev --optimize)
  cp index.php $OUTPUT_PATH/vendor/
  check_vendor
}

# Loads the autoloader of the package and the main classes of the libraries.
check_vendor() {
  local classes
  classes=$(printf "'%s'," "${VENDOR_CHECK_CLASSES[@]}")
  (cd $OUTPUT_PATH && php -r "require 'vendor/autoload.php'; \$missing = array(); foreach ( array( ${classes} ) as \$c ) { if ( ! class_exists( \$c ) ) { \$missing[] = \$c; } } if ( \$missing ) { fwrite( STDERR, 'Missing classes in vendor/: ' . implode( ', ', \$missing ) . PHP_EOL ); exit( 1 ); }") || exit 1
}

# Rebuilds the minified assets and fails if they differ from those in the repository.
check_assets() {
  npm run -s build
  if ! git diff --exit-code --stat -- '*.min.js' '*.min.css'; then
    echo "The minified assets are not up to date: run npm run build and commit them"
    exit 1
  fi
}

bundle() {
  create_dist
  if [[ -z "$ZIP_NAME" ]]; then
    OUTPUT_ZIP=no-unsafe-inline.zip
  else
    OUTPUT_ZIP=$ZIP_NAME
  fi
  echo "Zip: dist/$OUTPUT_ZIP"
  (cd $DIST_PATH && zip -q -r $OUTPUT_ZIP $PLUGIN_SLUG)
}

svnsync() {
  create_dist
  svn co -q https://plugins.svn.wordpress.org/no-unsafe-inline $SVN_PATH
  cp -r assets/* "$SVN_PATH/assets/"

  # we don't sync vendor if the lock file is the same
  #shasum "$SVN_PATH/trunk/composer.lock"
  #shasum "$OUTPUT_PATH/composer.lock"
  #if [[ $(shasum "$SVN_PATH/trunk/composer.lock" | head -c 40) == $(shasum "$OUTPUT_PATH/composer.lock" | head -c 40) ]]; then
  #  rsync -q -av --delete --delete-excluded --delete-before $OUTPUT_PATH/ $SVN_PATH/trunk --exclude vendor
  #  echo "## no differences in /vendor, similar lock files ##"
  #else
  #  rsync -q -av --delete --delete-excluded --delete-before $OUTPUT_PATH/ $SVN_PATH/trunk
  #fi
  rsync -q -av --delete --delete-excluded --delete-before $OUTPUT_PATH/ $SVN_PATH/trunk
  (cd $SVN_PATH && svn add --force . && svn diff && svn stat)
}

svnpush() {
  if (cd $SVN_PATH && svn status | grep -e ^?); then
    echo "There are changes not added to the SVN"
    exit 1
  fi

  if [ -z "$SVN_USERNAME" ]; then
    echo "You need to provide the username as SVN_USERNAME=myname"
    exit 1
  fi

  if [ -z "$SVN_PASSWORD" ]; then
    echo "You need to provide the username as SVN_PASSWORD=mypassword"
    exit 1
  fi

  if [ ! -d "$SVN_PATH/tags" ]; then
    echo "You need to run svnsync first"
    exit 1
  fi

  if [ ! -z "$SVN_TAG" ] && [ -d "$SVN_PATH/tags/$SVN_TAG" ]; then
    echo "The tag $SVN_TAG already exists"
    exit 1
  fi

  # remove from svn deleted files
  cd $SVN_PATH
  if [ ! -z "$(svn status | sed -e '/^!/!d' -e 's/^!//')" ]; then
    svn rm $(svn status | sed -e '/^!/!d' -e 's/^!//')
  fi

  if [ ! -z "$SVN_TAG" ]; then
    svn cp trunk tags/$SVN_TAG && svn ci -m "Version $SVN_TAG" --username $SVN_USERNAME --password $SVN_PASSWORD
  else
    svn ci -m "Sync trunk" --username $SVN_USERNAME --password $SVN_PASSWORD
  fi
}

#----------------------------------------------

case $COMMAND in
"up" | "down" | "setup" | "wordpress" | "deps" | "phpunit" | "test" | "format" | "console" | "bundle" | "svnsync" | "svnpush" | "check_assets")
  if [[ $VERBOSE == '--verbose' ]]; then
    set -ex
  else
    echo "Executing command $COMMAND..."
  fi

  eval $COMMAND
  ;;
*)
  echo "Command not supported: $COMMAND"
  ;;
esac
