@extends('layouts.app')
@section('title', 'Add Product')
@section('breadcrumb', 'PRODUCTS / ADD')
@section('content')
<x-v.page-header eyebrow="Catalog management" title="Add Product" subtitle="Set the product details and upload a clear package image for operators and replenishers." />
@include('products.form', ['product' => null])
@endsection
