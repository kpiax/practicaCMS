services:
  drupal:
    image: drupal:11-apache
    container_name: cc-drupal
    ports: ["8080:80"]
    volumes:
./modules/custom:/opt/drupal/web/modules/custom
./themes/custom:/opt/drupal/web/themes/custom
drupal_sites:/opt/drupal/web/sites
    depends_on: [db, ollama]
  db:
    image: mariadb:11
    container_name: cc-db
    environment:
      MARIADB_DATABASE: cc_advocats
      MARIADB_USER: cc_user
      MARIADB_PASSWORD: cc_pass
      MARIADB_ROOT_PASSWORD: root
    volumes: [db_data:/var/lib/mysql]
  ollama:
    image: ollama/ollama
    container_name: cc-ollama
    volumes: [ollama_data:/root/.ollama]
volumes:
  drupal_sites:
  db_data:
  ollama_data: