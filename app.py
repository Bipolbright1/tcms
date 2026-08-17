from flask import Flask, render_template, request, jsonify, send_file
from flask_sqlalchemy import SQLAlchemy
from flask_cors import CORS
from datetime import datetime
import json
import os
from io import BytesIO
from reportlab.pdfgen import canvas
from reportlab.lib.pagesizes import letter
from reportlab.lib.utils import ImageReader

app = Flask(__name__)
CORS(app)

# Configure SQLite database
app.config['SQLALCHEMY_DATABASE_URI'] = 'sqlite:///tax_system.db'
app.config['SQLALCHEMY_TRACK_MODIFICATIONS'] = False
db = SQLAlchemy(app)

# Database Models
class Taxpayer(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)
    business = db.Column(db.String(100))
    phone = db.Column(db.String(20))
    registration_date = db.Column(db.DateTime, default=datetime.utcnow)
    
    def to_dict(self):
        return {
            'id': self.id,
            'name': self.name,
            'business': self.business,
            'phone': self.phone,
            'registration_date': self.registration_date.strftime('%Y-%m-%d %H:%M')
        }

class TaxCategory(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), nullable=False)
    amount = db.Column(db.Float, nullable=False)
    
    def to_dict(self):
        return {
            'id': self.id,
            'name': self.name,
            'amount': self.amount
        }

class Payment(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    taxpayer_id = db.Column(db.Integer, db.ForeignKey('taxpayer.id'), nullable=False)
    amount = db.Column(db.Float, nullable=False)
    payment_date = db.Column(db.DateTime, default=datetime.utcnow)
    category_id = db.Column(db.Integer, db.ForeignKey('tax_category.id'))
    receipt_number = db.Column(db.String(50), unique=True)
    
    taxpayer = db.relationship('Taxpayer', backref='payments')
    category = db.relationship('TaxCategory', backref='payments')
    
    def to_dict(self):
        return {
            'id': self.id,
            'taxpayer_name': self.taxpayer.name if self.taxpayer else 'Unknown',
            'amount': self.amount,
            'payment_date': self.payment_date.strftime('%Y-%m-%d %H:%M'),
            'category': self.category.name if self.category else 'General',
            'receipt_number': self.receipt_number
        }

class AuditLog(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    action = db.Column(db.String(200), nullable=False)
    timestamp = db.Column(db.DateTime, default=datetime.utcnow)
    user = db.Column(db.String(50), default='admin')
    
    def to_dict(self):
        return {
            'id': self.id,
            'action': self.action,
            'timestamp': self.timestamp.strftime('%Y-%m-%d %H:%M:%S'),
            'user': self.user
        }

# Create database tables
with app.app_context():
    db.create_all()
    
    # Add sample data if database is empty
    if TaxCategory.query.count() == 0:
        sample_categories = [
            TaxCategory(name='Property Tax', amount=500.00),
            TaxCategory(name='Business Operating License', amount=300.00),
            TaxCategory(name='Market Fees', amount=50.00),
            TaxCategory(name='Sanitation Levy', amount=20.00)
        ]
        for cat in sample_categories:
            db.session.add(cat)
        db.session.commit()

# HTML Template
HTML_TEMPLATE = '''
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>District Assembly Tax System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1e3c72;
            --secondary-color: #2a5298;
            --accent-color: #ffd700;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        
        .navbar {
            background: var(--primary-color) !important;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .navbar-brand {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--accent-color) !important;
        }
        
        .sidebar {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-top: 20px;
        }
        
        .sidebar-btn {
            width: 100%;
            text-align: left;
            margin-bottom: 10px;
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            background: #f8f9fa;
            color: var(--primary-color);
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .sidebar-btn:hover {
            background: var(--primary-color);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar-btn i {
            margin-right: 10px;
            width: 20px;
        }
        
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-top: 20px;
            margin-bottom: 20px;
        }
        
        .dashboard-stat {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .dashboard-stat:hover {
            transform: translateY(-5px);
        }
        
        .dashboard-stat i {
            font-size: 2.5rem;
            margin-bottom: 10px;
            color: var(--accent-color);
        }
        
        .dashboard-stat h3 {
            font-size: 2rem;
            margin-bottom: 5px;
        }
        
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead {
            background: var(--primary-color);
            color: white;
        }
        
        .btn-primary {
            background: var(--primary-color);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
        }
        
        .btn-primary:hover {
            background: var(--secondary-color);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .btn-success {
            background: #28a745;
            border: none;
        }
        
        .btn-warning {
            background: var(--accent-color);
            border: none;
            color: var(--primary-color);
        }
        
        .modal-content {
            border-radius: 15px;
        }
        
        .modal-header {
            background: var(--primary-color);
            color: white;
            border-radius: 15px 15px 0 0;
        }
        
        .form-control, .form-select {
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            padding: 12px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(30, 60, 114, 0.25);
        }
        
        .badge {
            padding: 8px 12px;
            border-radius: 6px;
        }
        
        .badge-success {
            background: #d4edda;
            color: #155724;
        }
        
        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }
        
        .action-btns {
            display: flex;
            gap: 5px;
        }
        
        .action-btn {
            padding: 5px 10px;
            border-radius: 5px;
            border: none;
            transition: all 0.3s;
        }
        
        .action-btn:hover {
            transform: scale(1.1);
        }
        
        .edit-btn {
            background: #ffc107;
            color: #000;
        }
        
        .delete-btn {
            background: #dc3545;
            color: white;
        }
        
        .view-btn {
            background: #17a2b8;
            color: white;
        }
        
        @keyframes slideIn {
            from {
                transform: translateY(20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .animate-slide {
            animation: slideIn 0.5s ease-out;
        }
        
        .floating-alert {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            animation: slideIn 0.3s ease-out;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-dark">
        <div class="container-fluid">
            <span class="navbar-brand">
                <i class="fas fa-landmark me-2"></i>
                District Assembly Tax Management System
            </span>
            <div>
                <span class="text-white me-3">
                    <i class="fas fa-user-circle me-1"></i> Admin
                </span>
                <span class="text-white" id="currentTime"></span>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2">
                <div class="sidebar">
                    <button class="sidebar-btn" onclick="showSection('dashboard')">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </button>
                    <button class="sidebar-btn" onclick="showSection('taxpayers')">
                        <i class="fas fa-users"></i> Taxpayers
                    </button>
                    <button class="sidebar-btn" onclick="showSection('categories')">
                        <i class="fas fa-tags"></i> Tax Categories
                    </button>
                    <button class="sidebar-btn" onclick="showSection('payments')">
                        <i class="fas fa-money-bill-wave"></i> Payments
                    </button>
                    <button class="sidebar-btn" onclick="showSection('reports')">
                        <i class="fas fa-chart-bar"></i> Reports
                    </button>
                    <button class="sidebar-btn" onclick="showSection('audit')">
                        <i class="fas fa-history"></i> Audit Logs
                    </button>
                    <button class="sidebar-btn" onclick="backupData()">
                        <i class="fas fa-database"></i> Backup
                    </button>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <!-- Dashboard Section -->
                <div id="dashboard" class="content-card">
                    <h2 class="mb-4"><i class="fas fa-tachometer-alt me-2"></i>Dashboard Overview</h2>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="dashboard-stat">
                                <i class="fas fa-users"></i>
                                <h3 id="totalTaxpayers">0</h3>
                                <p>Total Taxpayers</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="dashboard-stat">
                                <i class="fas fa-tags"></i>
                                <h3 id="totalCategories">0</h3>
                                <p>Tax Categories</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="dashboard-stat">
                                <i class="fas fa-money-bill-wave"></i>
                                <h3 id="totalPayments">0</h3>
                                <p>Total Payments</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="dashboard-stat">
                                <i class="fas fa-chart-line"></i>
                                <h3 id="totalRevenue">₵0</h3>
                                <p>Total Revenue</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0">Recent Payments</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Taxpayer</th>
                                                    <th>Amount</th>
                                                    <th>Date</th>
                                                </tr>
                                            </thead>
                                            <tbody id="recentPayments">
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0">Recent Taxpayers</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Name</th>
                                                    <th>Business</th>
                                                    <th>Phone</th>
                                                </tr>
                                            </thead>
                                            <tbody id="recentTaxpayers">
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Taxpayers Section -->
                <div id="taxpayers" class="content-card" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2><i class="fas fa-users me-2"></i>Taxpayer Management</h2>
                        <button class="btn btn-primary" onclick="showAddTaxpayerModal()">
                            <i class="fas fa-plus me-2"></i>Add Taxpayer
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Business</th>
                                    <th>Phone</th>
                                    <th>Registration Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="taxpayersList">
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Categories Section -->
                <div id="categories" class="content-card" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2><i class="fas fa-tags me-2"></i>Tax Categories</h2>
                        <button class="btn btn-primary" onclick="showAddCategoryModal()">
                            <i class="fas fa-plus me-2"></i>Add Category
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Category Name</th>
                                    <th>Amount (₵)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="categoriesList">
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Payments Section -->
                <div id="payments" class="content-card" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2><i class="fas fa-money-bill-wave me-2"></i>Payment Entry</h2>
                        <button class="btn btn-primary" onclick="showAddPaymentModal()">
                            <i class="fas fa-plus me-2"></i>Record Payment
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Receipt #</th>
                                    <th>Taxpayer</th>
                                    <th>Amount</th>
                                    <th>Category</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="paymentsList">
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Reports Section -->
                <div id="reports" class="content-card" style="display:none;">
                    <h2 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Financial Reports</h2>
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body text-center">
                                    <h5 class="card-title">Total Revenue</h5>
                                    <h2 class="text-primary" id="reportTotalRevenue">₵0</h2>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body text-center">
                                    <h5 class="card-title">Total Payments</h5>
                                    <h2 class="text-success" id="reportTotalPayments">0</h2>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body text-center">
                                    <h5 class="card-title">Active Taxpayers</h5>
                                    <h2 class="text-info" id="reportActiveTaxpayers">0</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <button class="btn btn-success" onclick="generateReport()">
                        <i class="fas fa-file-pdf me-2"></i>Generate PDF Report
                    </button>
                </div>
                
                <!-- Audit Logs Section -->
                <div id="audit" class="content-card" style="display:none;">
                    <h2 class="mb-4"><i class="fas fa-history me-2"></i>Audit Logs</h2>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>User</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="auditLogsList">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Taxpayer Modal -->
    <div class="modal fade" id="addTaxpayerModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Taxpayer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="taxpayerForm">
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="taxpayerName" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Business Name</label>
                            <input type="text" class="form-control" id="taxpayerBusiness">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" id="taxpayerPhone" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="addTaxpayer()">Add Taxpayer</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Category Modal -->
    <div class="modal fade" id="addCategoryModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Tax Category</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="categoryForm">
                        <div class="mb-3">
                            <label class="form-label">Category Name</label>
                            <input type="text" class="form-control" id="categoryName" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Amount (₵)</label>
                            <input type="number" step="0.01" class="form-control" id="categoryAmount" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="addCategory()">Add Category</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Payment Modal -->
    <div class="modal fade" id="addPaymentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Record Payment</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="paymentForm">
                        <div class="mb-3">
                            <label class="form-label">Taxpayer</label>
                            <select class="form-select" id="paymentTaxpayer" required>
                                <option value="">Select Taxpayer</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tax Category</label>
                            <select class="form-select" id="paymentCategory" required>
                                <option value="">Select Category</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Amount (₵)</label>
                            <input type="number" step="0.01" class="form-control" id="paymentAmount" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="addPayment()">Record Payment</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    
    <script>
        // API Base URL
        const API_BASE = '';
        
        // Show current time
        function updateTime() {
            const now = new Date();
            document.getElementById('currentTime').innerHTML = 
                '<i class="far fa-clock me-1"></i>' + now.toLocaleString();
        }
        setInterval(updateTime, 1000);
        updateTime();
        
        // Show section
        function showSection(sectionId) {
            document.querySelectorAll('.content-card').forEach(card => {
                card.style.display = 'none';
            });
            document.getElementById(sectionId).style.display = 'block';
            
            // Load data based on section
            if (sectionId === 'dashboard') loadDashboard();
            else if (sectionId === 'taxpayers') loadTaxpayers();
            else if (sectionId === 'categories') loadCategories();
            else if (sectionId === 'payments') loadPayments();
            else if (sectionId === 'reports') loadReports();
            else if (sectionId === 'audit') loadAuditLogs();
        }
        
        // Load Dashboard
        async function loadDashboard() {
            try {
                const [taxpayersRes, paymentsRes, categoriesRes] = await Promise.all([
                    fetch('/api/taxpayers'),
                    fetch('/api/payments'),
                    fetch('/api/categories')
                ]);
                
                const taxpayers = await taxpayersRes.json();
                const payments = await paymentsRes.json();
                const categories = await categoriesRes.json();
                
                const totalRevenue = payments.reduce((sum, p) => sum + p.amount, 0);
                
                document.getElementById('totalTaxpayers').textContent = taxpayers.length;
                document.getElementById('totalCategories').textContent = categories.length;
                document.getElementById('totalPayments').textContent = payments.length;
                document.getElementById('totalRevenue').textContent = '₵' + totalRevenue.toFixed(2);
                
                // Recent payments
                const recentPayments = payments.slice(-5).reverse();
                document.getElementById('recentPayments').innerHTML = recentPayments.map(p => `
                    <tr>
                        <td>${p.taxpayer_name}</td>
                        <td>₵${p.amount.toFixed(2)}</td>
                        <td>${new Date(p.payment_date).toLocaleDateString()}</td>
                    </tr>
                `).join('');
                
                // Recent taxpayers
                const recentTaxpayers = taxpayers.slice(-5).reverse();
                document.getElementById('recentTaxpayers').innerHTML = recentTaxpayers.map(t => `
                    <tr>
                        <td>${t.name}</td>
                        <td>${t.business || '-'}</td>
                        <td>${t.phone}</td>
                    </tr>
                `).join('');
            } catch (error) {
                showAlert('Error loading dashboard', 'danger');
            }
        }
        
        // Load Taxpayers
        async function loadTaxpayers() {
            try {
                const response = await fetch('/api/taxpayers');
                const taxpayers = await response.json();
                
                document.getElementById('taxpayersList').innerHTML = taxpayers.map(t => `
                    <tr>
                        <td>${t.id}</td>
                        <td>${t.name}</td>
                        <td>${t.business || '-'}</td>
                        <td>${t.phone}</td>
                        <td>${new Date(t.registration_date).toLocaleDateString()}</td>
                        <td class="action-btns">
                            <button class="action-btn view-btn" onclick="viewTaxpayer(${t.id})">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button class="action-btn edit-btn" onclick="editTaxpayer(${t.id})">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="action-btn delete-btn" onclick="deleteTaxpayer(${t.id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join('');
            } catch (error) {
                showAlert('Error loading taxpayers', 'danger');
            }
        }
        
        // Load Categories
        async function loadCategories() {
            try {
                const response = await fetch('/api/categories');
                const categories = await response.json();
                
                document.getElementById('categoriesList').innerHTML = categories.map(c => `
                    <tr>
                        <td>${c.id}</td>
                        <td>${c.name}</td>
                        <td>₵${c.amount.toFixed(2)}</td>
                        <td class="action-btns">
                            <button class="action-btn edit-btn" onclick="editCategory(${c.id})">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="action-btn delete-btn" onclick="deleteCategory(${c.id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join('');
            } catch (error) {
                showAlert('Error loading categories', 'danger');
            }
        }
        
        // Load Payments
        async function loadPayments() {
            try {
                const response = await fetch('/api/payments');
                const payments = await response.json();
                
                document.getElementById('paymentsList').innerHTML = payments.map(p => `
                    <tr>
                        <td><span class="badge badge-success">${p.receipt_number}</span></td>
                        <td>${p.taxpayer_name}</td>
                        <td>₵${p.amount.toFixed(2)}</td>
                        <td>${p.category}</td>
                        <td>${new Date(p.payment_date).toLocaleString()}</td>
                        <td class="action-btns">
                            <button class="action-btn view-btn" onclick="viewReceipt(${p.id})">
                                <i class="fas fa-receipt"></i>
                            </button>
                        </td>
                    </tr>
                `).join('');
            } catch (error) {
                showAlert('Error loading payments', 'danger');
            }
        }
        
        // Load Reports
        async function loadReports() {
            try {
                const [taxpayersRes, paymentsRes] = await Promise.all([
                    fetch('/api/taxpayers'),
                    fetch('/api/payments')
                ]);
                
                const taxpayers = await taxpayersRes.json();
                const payments = await paymentsRes.json();
                
                const totalRevenue = payments.reduce((sum, p) => sum + p.amount, 0);
                
                document.getElementById('reportTotalRevenue').textContent = '₵' + totalRevenue.toFixed(2);
                document.getElementById('reportTotalPayments').textContent = payments.length;
                document.getElementById('reportActiveTaxpayers').textContent = taxpayers.length;
            } catch (error) {
                showAlert('Error loading reports', 'danger');
            }
        }
        
        // Load Audit Logs
        async function loadAuditLogs() {
            try {
                const response = await fetch('/api/audit-logs');
                const logs = await response.json();
                
                document.getElementById('auditLogsList').innerHTML = logs.map(log => `
                    <tr>
                        <td>${log.timestamp}</td>
                        <td>${log.user}</td>
                        <td>${log.action}</td>
                    </tr>
                `).join('');
            } catch (error) {
                showAlert('Error loading audit logs', 'danger');
            }
        }
        
        // Show Add Taxpayer Modal
        function showAddTaxpayerModal() {
            document.getElementById('taxpayerName').value = '';
            document.getElementById('taxpayerBusiness').value = '';
            document.getElementById('taxpayerPhone').value = '';
            new bootstrap.Modal(document.getElementById('addTaxpayerModal')).show();
        }
        
        // Add Taxpayer
        async function addTaxpayer() {
            const name = document.getElementById('taxpayerName').value;
            const business = document.getElementById('taxpayerBusiness').value;
            const phone = document.getElementById('taxpayerPhone').value;
            
            if (!name || !phone) {
                showAlert('Please fill all required fields', 'warning');
                return;
            }
            
            try {
                const response = await fetch('/api/taxpayers', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({name, business, phone})
                });
                
                if (response.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('addTaxpayerModal')).hide();
                    loadTaxpayers();
                    showAlert('Taxpayer added successfully', 'success');
                }
            } catch (error) {
                showAlert('Error adding taxpayer', 'danger');
            }
        }
        
        // Show Add Category Modal
        function showAddCategoryModal() {
            document.getElementById('categoryName').value = '';
            document.getElementById('categoryAmount').value = '';
            new bootstrap.Modal(document.getElementById('addCategoryModal')).show();
        }
        
        // Add Category
        async function addCategory() {
            const name = document.getElementById('categoryName').value;
            const amount = parseFloat(document.getElementById('categoryAmount').value);
            
            if (!name || !amount) {
                showAlert('Please fill all fields', 'warning');
                return;
            }
            
            try {
                const response = await fetch('/api/categories', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({name, amount})
                });
                
                if (response.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('addCategoryModal')).hide();
                    loadCategories();
                    showAlert('Category added successfully', 'success');
                }
            } catch (error) {
                showAlert('Error adding category', 'danger');
            }
        }
        
        // Show Add Payment Modal
        async function showAddPaymentModal() {
            try {
                const [taxpayersRes, categoriesRes] = await Promise.all([
                    fetch('/api/taxpayers'),
                    fetch('/api/categories')
                ]);
                
                const taxpayers = await taxpayersRes.json();
                const categories = await categoriesRes.json();
                
                const taxpayerSelect = document.getElementById('paymentTaxpayer');
                taxpayerSelect.innerHTML = '<option value="">Select Taxpayer</option>' +
                    taxpayers.map(t => `<option value="${t.id}">${t.name}</option>`).join('');
                
                const categorySelect = document.getElementById('paymentCategory');
                categorySelect.innerHTML = '<option value="">Select Category</option>' +
                    categories.map(c => `<option value="${c.id}" data-amount="${c.amount}">${c.name} (₵${c.amount})</option>`).join('');
                
                document.getElementById('paymentAmount').value = '';
                
                // Auto-fill amount when category is selected
                categorySelect.onchange = function() {
                    const selected = this.options[this.selectedIndex];
                    if (selected.value) {
                        document.getElementById('paymentAmount').value = selected.dataset.amount;
                    }
                };
                
                new bootstrap.Modal(document.getElementById('addPaymentModal')).show();
            } catch (error) {
                showAlert('Error loading form data', 'danger');
            }
        }
        
        // Add Payment
        async function addPayment() {
            const taxpayer_id = document.getElementById('paymentTaxpayer').value;
            const category_id = document.getElementById('paymentCategory').value;
            const amount = parseFloat(document.getElementById('paymentAmount').value);
            
            if (!taxpayer_id || !category_id || !amount) {
                showAlert('Please fill all fields', 'warning');
                return;
            }
            
            try {
                const response = await fetch('/api/payments', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({taxpayer_id, category_id, amount})
                });
                
                if (response.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('addPaymentModal')).hide();
                    loadPayments();
                    showAlert('Payment recorded successfully', 'success');
                }
            } catch (error) {
                showAlert('Error recording payment', 'danger');
            }
        }
        
        // Generate Report
        async function generateReport() {
            try {
                const [taxpayersRes, paymentsRes] = await Promise.all([
                    fetch('/api/taxpayers'),
                    fetch('/api/payments')
                ]);
                
                const taxpayers = await taxpayersRes.json();
                const payments = await paymentsRes.json();
                
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF();
                
                doc.setFontSize(20);
                doc.text('District Assembly Tax Report', 20, 20);
                
                doc.setFontSize(12);
                doc.text(`Generated: ${new Date().toLocaleString()}`, 20, 30);
                
                // Summary
                doc.setFontSize(16);
                doc.text('Summary', 20, 45);
                
                doc.setFontSize(12);
                const totalRevenue = payments.reduce((sum, p) => sum + p.amount, 0);
                doc.text(`Total Taxpayers: ${taxpayers.length}`, 20, 55);
                doc.text(`Total Payments: ${payments.length}`, 20, 62);
                doc.text(`Total Revenue: ₵${totalRevenue.toFixed(2)}`, 20, 69);
                
                // Payments table
                doc.text('Recent Payments', 20, 85);
                doc.autoTable({
                    startY: 90,
                    head: [['Receipt #', 'Taxpayer', 'Amount', 'Date']],
                    body: payments.slice(-10).map(p => [
                        p.receipt_number,
                        p.taxpayer_name,
                        `₵${p.amount.toFixed(2)}`,
                        new Date(p.payment_date).toLocaleDateString()
                    ])
                });
                
                doc.save('tax_report.pdf');
            } catch (error) {
                showAlert('Error generating report', 'danger');
            }
        }
        
        // Backup Data
        async function backupData() {
            try {
                const response = await fetch('/api/backup');
                const blob = await response.blob();
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `backup_${new Date().toISOString().split('T')[0]}.json`;
                a.click();
                showAlert('Backup downloaded successfully', 'success');
            } catch (error) {
                showAlert('Error creating backup', 'danger');
            }
        }
        
        // Show Alert
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show floating-alert`;
            alertDiv.role = 'alert';
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            document.body.appendChild(alertDiv);
            setTimeout(() => alertDiv.remove(), 5000);
        }
        
        // Delete functions (implement as needed)
        async function deleteTaxpayer(id) {
            if (confirm('Are you sure you want to delete this taxpayer?')) {
                try {
                    await fetch(`/api/taxpayers/${id}`, {method: 'DELETE'});
                    loadTaxpayers();
                    showAlert('Taxpayer deleted', 'success');
                } catch (error) {
                    showAlert('Error deleting', 'danger');
                }
            }
        }
        
        async function deleteCategory(id) {
            if (confirm('Are you sure you want to delete this category?')) {
                try {
                    await fetch(`/api/categories/${id}`, {method: 'DELETE'});
                    loadCategories();
                    showAlert('Category deleted', 'success');
                } catch (error) {
                    showAlert('Error deleting', 'danger');
                }
            }
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', () => {
            showSection('dashboard');
        });
    </script>
</body>
</html>
'''

# API Routes
@app.route('/')
def index():
    return HTML_TEMPLATE

@app.route('/api/taxpayers', methods=['GET', 'POST'])
def handle_taxpayers():
    if request.method == 'GET':
        taxpayers = Taxpayer.query.all()
        return jsonify([t.to_dict() for t in taxpayers])
    
    elif request.method == 'POST':
        data = request.json
        taxpayer = Taxpayer(
            name=data['name'],
            business=data.get('business', ''),
            phone=data['phone']
        )
        db.session.add(taxpayer)
        
        # Add audit log
        log = AuditLog(action=f"Added taxpayer: {data['name']}")
        db.session.add(log)
        
        db.session.commit()
        return jsonify(taxpayer.to_dict()), 201

@app.route('/api/taxpayers/<int:id>', methods=['DELETE'])
def delete_taxpayer(id):
    taxpayer = db.session.get(Taxpayer, id)
    if taxpayer is None:
        return jsonify({'error': 'Not found'}), 404
    db.session.delete(taxpayer)
    
    log = AuditLog(action=f"Deleted taxpayer: {taxpayer.name}")
    db.session.add(log)
    
    db.session.commit()
    return jsonify({'message': 'Deleted'})

@app.route('/api/categories', methods=['GET', 'POST'])
def handle_categories():
    if request.method == 'GET':
        categories = TaxCategory.query.all()
        return jsonify([c.to_dict() for c in categories])
    
    elif request.method == 'POST':
        data = request.json
        category = TaxCategory(
            name=data['name'],
            amount=float(data['amount'])
        )
        db.session.add(category)
        
        log = AuditLog(action=f"Added category: {data['name']}")
        db.session.add(log)
        
        db.session.commit()
        return jsonify(category.to_dict()), 201

@app.route('/api/categories/<int:id>', methods=['DELETE'])
def delete_category(id):
    category = db.session.get(TaxCategory, id)
    if category is None:
        return jsonify({'error': 'Not found'}), 404
    db.session.delete(category)
    
    log = AuditLog(action=f"Deleted category: {category.name}")
    db.session.add(log)
    
    db.session.commit()
    return jsonify({'message': 'Deleted'})

@app.route('/api/payments', methods=['GET', 'POST'])
def handle_payments():
    if request.method == 'GET':
        payments = Payment.query.order_by(Payment.payment_date.desc()).all()
        return jsonify([p.to_dict() for p in payments])
    
    elif request.method == 'POST':
        data = request.json
        import uuid
        receipt = f"RCP-{uuid.uuid4().hex[:8].upper()}"
        
        payment = Payment(
            taxpayer_id=data['taxpayer_id'],
            category_id=data['category_id'],
            amount=float(data['amount']),
            receipt_number=receipt
        )
        db.session.add(payment)
        
        taxpayer = db.session.get(Taxpayer, data['taxpayer_id'])
        log = AuditLog(action=f"Payment recorded: ₵{data['amount']} from {taxpayer.name}")
        db.session.add(log)
        
        db.session.commit()
        return jsonify(payment.to_dict()), 201

@app.route('/api/audit-logs')
def get_audit_logs():
    logs = AuditLog.query.order_by(AuditLog.timestamp.desc()).limit(50).all()
    return jsonify([l.to_dict() for l in logs])

@app.route('/api/backup')
def backup():
    data = {
        'taxpayers': [t.to_dict() for t in Taxpayer.query.all()],
        'categories': [c.to_dict() for c in TaxCategory.query.all()],
        'payments': [p.to_dict() for p in Payment.query.all()],
        'audit_logs': [l.to_dict() for l in AuditLog.query.all()]
    }
    
    json_str = json.dumps(data, indent=2)
    return json_str, 200, {
        'Content-Type': 'application/json',
        'Content-Disposition': f'attachment; filename=backup_{datetime.now().strftime("%Y%m%d")}.json'
    }

if __name__ == '__main__':
    app.run(debug=True, port=5000)