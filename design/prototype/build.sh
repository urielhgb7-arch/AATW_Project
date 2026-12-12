#!/bin/sh
# Assemble the single-file prototype from src/ parts.
cd "$(dirname "$0")"
{
  cat src/01-head.html
  cat src/02-body.html
  echo '<script>'
  cat src/03-data.js src/04-backoffice.js src/05-parent.js src/06-docs.js src/07-app.js
  echo '</script>'
} > index.html
