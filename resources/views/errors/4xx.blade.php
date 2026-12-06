@extends('errors.layout', ['status' => isset($exception) ? $exception->getStatusCode() : 400])
