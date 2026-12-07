
pipeline {
    agent any

    tools {
        nodejs 'NodeJS-22'
    }

    options {
        disableConcurrentBuilds()
    }

    stages {
        stage('Check NodeJS') {
            steps {
                sh 'node --version'
                sh 'npm --version'
            }
        }

        stage('Checkout') {
            steps {
                echo 'Checking out Program Manager project...'
                checkout scm
            }
        }

        stage('Verify Project') {
            steps {
                echo 'Checking project files...'

                sh '''
                    set -e

                    test -f compose.yaml
                    test -f Dockerfile.php
                    test -f program-manager-angular/Dockerfile
                    test -d program-manager-angular

                    echo "Project files verified."
                '''
            }
        }

        stage('Build Angular') {
            steps {
                dir('program-manager-angular') {
                    sh 'npm ci'
                    sh 'npm run build -- --configuration production --base-href /app/'
                }

                stash name: 'project-files',
                      includes: '**/*',
                      excludes: '**/node_modules/**,**/.git/**,**/.env,**/*.tar',
                      useDefaultExcludes: false
            }
        }

        stage('Build Docker Images') {
            agent {
                label 'docker'
            }

            steps {
                unstash 'project-files'

                echo 'Building PHP backend Docker image...'

                sh '''
                    set -e

                    docker build \
                        -t program-manager-backend:ci-${BUILD_NUMBER} \
                        -f Dockerfile.php .

                    echo "Building Angular frontend Docker image..."

                    docker build \
                        -t program-manager-frontend:ci-${BUILD_NUMBER} \
                        ./program-manager-angular
                '''
            }
        }

        stage('Verify Docker Images') {
            agent {
                label 'docker'
            }

            steps {
                echo 'Checking newly built Docker images...'

                sh '''
                    set -e

                    docker image inspect \
                        program-manager-backend:ci-${BUILD_NUMBER}

                    docker image inspect \
                        program-manager-frontend:ci-${BUILD_NUMBER}

                    echo "Both Docker images verified."
                '''
            }
        }

        stage('Deploy to Docker Desktop') {
            agent {
                label 'docker'
            }
            steps {
                unstash 'project-files'
                withCredentials([
                    file(credentialsId: 'program-manager-env', variable: 'PM_ENV_FILE')
                ]) {
                    sh '''
                        set -eu
                        set +x

                        test -s "$PM_ENV_FILE"
                        test -f compose.yaml

                        echo "Checking Jenkins-built images..."
                        docker image inspect --format '{{.Id}}' program-manager-backend:ci-${BUILD_NUMBER} > /dev/null
                        docker image inspect --format '{{.Id}}' program-manager-frontend:ci-${BUILD_NUMBER} > /dev/null

                        echo "Checking existing MySQL container..."
                        test "$(docker inspect --format '{{.State.Running}}' program-manager-db)" = "true"

                        PROJECT_NAME=$(docker inspect --format '{{ index .Config.Labels "com.docker.compose.project" }}' program-manager-db)
                        test -n "$PROJECT_NAME"
                        test "$PROJECT_NAME" != "<no value>"

                        echo "Verifying application containers belong to the same Compose project..."
                        for container in program-manager-php program-manager-angular; do
                            test "$(docker inspect --format '{{ index .Config.Labels "com.docker.compose.project" }}' "$container")" = "$PROJECT_NAME"
                        done

                        echo "Tagging images for deployment..."
                        docker tag program-manager-backend:ci-${BUILD_NUMBER} program-manager-backend:latest
                        docker tag program-manager-frontend:ci-${BUILD_NUMBER} program-manager-frontend:latest

                        echo "Updating PHP and Angular only (MySQL untouched)..."
                        docker compose -p "$PROJECT_NAME" --env-file "$PM_ENV_FILE" -f compose.yaml \
                            up -d --no-deps --no-build --force-recreate php angular

                        echo "Verifying services..."
                        test "$(docker inspect --format '{{.State.Running}}' program-manager-php)" = "true"
                        test "$(docker inspect --format '{{.State.Running}}' program-manager-angular)" = "true"
                        test "$(docker inspect --format '{{.State.Running}}' program-manager-db)" = "true"

                        docker compose -p "$PROJECT_NAME" --env-file "$PM_ENV_FILE" -f compose.yaml ps
                        echo "Docker Desktop deployment completed. MySQL container was preserved."
                    '''
                }
            }
        }

        stage('Success') {
            steps {
                echo 'Program Manager CI build and Docker Desktop deployment completed.'
                echo 'Docker images built, verified and deployed.'
                echo 'MySQL was not recreated. Kubernetes deployment remains separate.'
            }
        }
    }
}