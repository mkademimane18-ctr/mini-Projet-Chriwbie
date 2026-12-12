
import os
import pandas as pd
import matplotlib.pyplot as plt
from pymongo import MongoClient
from dotenv import load_dotenv

# Charger les variables du fichier .env
load_dotenv()

uri = os.getenv("MONGODB_URI")

# Connexion à MongoDB Atlas
client = MongoClient(uri)
client.admin.command("ping")

db = client["quickannonces"]
collection = db["annonces_validees"]

# Récupérer les annonces
annonces = list(collection.find())

# Créer un DataFrame
df = pd.DataFrame(annonces)

# Supprimer la colonne technique _id
df = df.drop(columns=["_id"], errors="ignore")

print("=== LES ANNONCES ===")
print(df)

# Statistiques
print("\n=== STATISTIQUES ===")
print(df[["prix"]].describe())

# Graphique : nombre d'annonces par ville
annonces_ville = df.groupby("ville").size()

plt.figure(figsize=(8, 5))
annonces_ville.plot(kind="bar")

plt.title("Nombre d'annonces par ville")
plt.xlabel("Ville")
plt.ylabel("Nombre d'annonces")
plt.xticks(rotation=0)
plt.tight_layout()

# Enregistrer le graphique
plt.savefig("graphique_annonces_ville.png")

# Afficher le graphique
plt.show()

# Exporter les données vers un fichier CSV
df.to_csv("rapport_annonces_ville.csv", index=False, encoding="utf-8-sig")

print("\nRapport CSV créé avec succès !")

client.close()
