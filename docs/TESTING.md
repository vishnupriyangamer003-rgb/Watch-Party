# Testing Guide

## Backend
```bash
cd backend
composer validate
php artisan route:list
php artisan config:clear
php artisan test
```

## Flutter
```bash
cd frontend
flutter pub get
flutter analyze
flutter test
```
