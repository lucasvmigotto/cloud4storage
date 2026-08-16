PLUGIN_NAME    := cloud4storage
VERSION        := $(shell grep -oP "'PLUGIN_CLOUD4STORAGE_VERSION',\s*'\K[^']+" setup.php)
ARCHIVE_NAME   := $(PLUGIN_NAME)-$(VERSION).tar.bz2
DIST_DIR       := dist
EXCLUDE_FLAGS  := --exclude='.git' \
                  --exclude='.github' \
                  --exclude='node_modules' \
                  --exclude='assets/scss' \
                  --exclude='assets/ts' \
                  --exclude='dist_ts' \
                  --exclude='*.map' \
                  --exclude='tests' \
                  --exclude='Makefile' \
                  --exclude='package.json' \
                  --exclude='tsconfig.json' \
                  --exclude='.gitignore' \
                  --exclude='composer.lock' \
                  --exclude='bun.lock' \
                  --exclude='bun.lockb' \
                  --exclude='package-lock.json' \
                  --exclude='dist'

.PHONY: all build deps clean dist test

all: deps build dist

deps:
	bun install --frozen-lockfile
	composer install --no-dev --optimize-autoloader

build:
	bun run build

test:
	./vendor/bin/phpunit --configuration tests/phpunit.xml

dist: deps build
	mkdir -p $(DIST_DIR)
	tar -cjf $(DIST_DIR)/$(ARCHIVE_NAME) $(EXCLUDE_FLAGS) \
	    --transform 's|^\.|$(PLUGIN_NAME)|' .
	@echo "Created: $(DIST_DIR)/$(ARCHIVE_NAME)"
	@sha256sum $(DIST_DIR)/$(ARCHIVE_NAME) > $(DIST_DIR)/$(ARCHIVE_NAME).sha256

clean:
	rm -rf $(DIST_DIR) dist_ts node_modules vendor css/cloud4storage.css js/cloud4storage.min.js
