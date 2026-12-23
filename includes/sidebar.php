<!-- SIDEBAR -->

<aside class="admin-sidebar" id="adminSidebar" aria-label="Main navigation">
  <div class="sidebar-header">
    <a class="brand-mark" href="dashboard.php" aria-label="dashboard">
      <span class="brand-icon"><span class="brand-title">IMS</span></span>
      <span class="brand-copy">
        <span class="brand-title">InvoiceSys</span>
        <span class="brand-subtitle" id="sidebarUserName">
          <?= htmlspecialchars($_SESSION['user_name']) ?>
        </span>
    </a>
  </div>

  <nav class="sidebar-nav">
    <a class="nav-link" href="dashboard.php" title="Dashbaord">
      <span class="nav-icon"><i class="bi bi-speedometer2" aria-hidden="true"></i></span>
      <span class="nav-text">Dashboard</span>
    </a>

    <!-- ADMIN DASHBOARD -->
    <?php if ($_SESSION['role'] == "Admin") { ?>

      <!-- CONTACTS / CLIENTS -->
      <a class="nav-link" href="add_contact.php" title="Add Contact">
        <span class="nav-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
        <span class="nav-text">Add Contact</span>
      </a>
      <a class="nav-link" href="manage_contact.php" title="Manage Contact">
        <span class="nav-icon"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Contacts</span>
      </a>


      <!-- PRODUCTS -->
      <a class="nav-link" href="add_product.php" title="Add Product">
        <span class="nav-icon"><i class="bi bi-plus-circle" aria-hidden="true"></i></span>
        <span class="nav-text">Add Product</span>
      </a>
      <a class="nav-link" href="manage_product.php" title="Manage Product">
        <span class="nav-icon"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Products</span>
      </a>


      <!-- INVOICE -->

      <a class="nav-link" href="add_invoice.php" title="Add Invoice">
        <span class="nav-icon"><i class="bi bi-plus-square" aria-hidden="true"></i></span>
        <span class="nav-text">Add Invoice</span>
      </a>
      <!-- Draft invoices -->
      <a class="nav-link" href="manage_draft_invoice.php" title="Draft Invoices">
        <span class="nav-icon"><i class="bi bi-file-text" aria-hidden="true"></i></span>
        <span class="nav-text">Draft Invoices</span>
      </a>
      <a class="nav-link" href="manage_invoice.php" title="Manage Invoices">
        <span class="nav-icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Invoice</span>
      </a>


      <!-- USERS -->
      <a class="nav-link" href="users.php" title="Users">
        <span class="nav-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
        <span class="nav-text">Users</span>
      </a>

      <!-- USER DASHBOARD -->

    <?php } else { ?>

       <!-- CONTACTS / CLIENTS -->
      <a class="nav-link" href="add_contact.php" title="Add Contact">
        <span class="nav-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
        <span class="nav-text">Add Contact</span>
      </a>
      <a class="nav-link" href="manage_contact.php" title="Manage Contacts">
        <span class="nav-icon"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Contacts</span>
      </a>


      <!-- PRODUCTS -->
      <a class="nav-link" href="add_product.php" title="Add Product">
        <span class="nav-icon"><i class="bi bi-plus-circle" aria-hidden="true"></i></span>
        <span class="nav-text">Add Product</span>
      </a>
      <a class="nav-link" href="manage_product.php" title="Manage Products">
        <span class="nav-icon"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Products</span>
      </a>


      <!-- INVOICE -->

      <a class="nav-link" href="add_invoice.php" title="Add Invoice">
        <span class="nav-icon"><i class="bi bi-plus-square" aria-hidden="true"></i></span>
        <span class="nav-text">Add Invoice</span>
      </a>
      <!-- Draft invoices -->
      <a class="nav-link" href="manage_draft_invoice.php" title="Draft Invoices">
        <span class="nav-icon"><i class="bi bi-file-text" aria-hidden="true"></i></span>
        <span class="nav-text">Draft Invoices</span>
      </a>
      <a class="nav-link" href="manage_invoice.php" title="Manage Invoice">
        <span class="nav-icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
        <span class="nav-text">Manage Invoice</span>
      </a>
    <?php } ?>


  </nav>
</aside>
<script>
  // Highlight the current page in the sidebar
  (function () {
    var page = window.location.pathname.split("/").pop() || "dashboard.php";

    // Pages without their own menu item belong to a parent item
    var parents = {
      "edit_contact.php": "manage_contact.php",
      "manage_archived_contacts.php": "manage_contact.php",
      "profile.php": "manage_contact.php",
      "edit_product.php": "manage_product.php",
      "manage_archived_products.php": "manage_product.php",
      "edit_invoice.php": "manage_invoice.php",
      "manage_archived_invoices.php": "manage_invoice.php",
      "user_update.php": "users.php"
    };
    var current = parents[page] || page;

    document.querySelectorAll("#adminSidebar .sidebar-nav .nav-link").forEach(function (link) {
      var active = link.getAttribute("href") === current;
      link.classList.toggle("active", active);
      if (active) link.setAttribute("aria-current", "page");
    });
  })();
</script>