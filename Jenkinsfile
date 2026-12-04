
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

        stage('Kubernetes Deployment') {
            steps {
                echo 'Kubernetes deployment is not enabled yet.'
                echo 'Next: configure image registry and Kubernetes credentials.'
                echo 'Existing Program Manager deployment remains unchanged.'
            }
        }

        stage('Success') {
            steps {
                echo 'Program Manager CI build stages completed.'
                echo 'Docker images built and verified.'
                echo 'Kubernetes deployment has NOT been performed.'
            }
        }
    }
}