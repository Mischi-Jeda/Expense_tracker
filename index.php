
    <style>
        body {
            font-family:'Segoe UI', sans-serif;
            margin: 0;
            padding: 40px;
        }
        .index {
            background-color: #d467ff;
            color: white;
            padding: 0px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 15px;
        }
        .index h1 {
            text-align: left;
            font-size: 2rem;
        }
        .index ul {
            text-align: right;
            list-style-type: none;
            padding: 0;
        }
        .index ul li {
            display: inline-block;
            margin: 0 15px;
        }
        .index ul li a {
            color: white;
            text-decoration: none;
            font-size: 1rem;
        }
        .index ul li a:hover {
            text-decoration: underline;
        }
    </style>


    
    <div class="index">
        <h1>Expense Tracker</h1>
        <ul>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="accounts.php">Accounts</a></li>
            <li><a href="categories.php">Categories</a></li>
            <li><a href="logout.php">Log-out</a></li>
        </ul>
    </div>