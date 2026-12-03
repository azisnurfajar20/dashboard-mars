@extends('errors.metis', ['status' => $exception->getStatusCode(), 'heading' => 'Server mengalami kendala', 'description' => 'Silakan coba lagi dalam beberapa saat.'])
