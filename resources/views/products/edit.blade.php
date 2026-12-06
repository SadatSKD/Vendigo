@extends('layouts.app')
@section('title', 'Edit Product')
@section('breadcrumb', 'PRODUCTS / EDIT')
@section('content')
<x-v.page-header eyebrow="Catalog management" title="Edit Product" subtitle="Keep the package image and price current for the whole fleet." />
@include('products.form', ['product' => $product])
@endsection
